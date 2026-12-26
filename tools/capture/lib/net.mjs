// Rețea: limită de ritm per gazdă, reîncercări cu backoff, lanț de redirecționări, robots.txt, detecție challenge.
import { UA, UA_TOKEN, sleep } from './util.mjs';

/** Pagina de verificare anti-bot a găzduirii („One moment, please...") – NU este conținut și NU o ocolim. */
export function looksLikeChallenge(body) {
  if (!body || body.length > 100_000) return false;
  const text = body.toString('utf8', 0, Math.min(body.length, 20_000));
  return /<title>\s*One moment, please/i.test(text)
    || /Please wait while your request is being verified/i.test(text)
    || (/<title>\s*Just a moment/i.test(text) && /challenge/i.test(text));
}

export function parseRobots(text, uaToken = UA_TOKEN) {
  const groups = []; const sitemaps = [];
  let cur = null, lastWasAgent = false;
  for (const raw of text.split(/\r?\n/)) {
    const line = raw.replace(/#.*$/, '').trim();
    const idx = line.indexOf(':');
    if (idx < 0) continue;
    const key = line.slice(0, idx).trim().toLowerCase(), value = line.slice(idx + 1).trim();
    if (key === 'user-agent') {
      if (!lastWasAgent) { cur = { agents: [], rules: [] }; groups.push(cur); }
      cur.agents.push(value.toLowerCase()); lastWasAgent = true; continue;
    }
    lastWasAgent = false;
    if (key === 'sitemap') sitemaps.push(value);
    else if ((key === 'disallow' || key === 'allow') && cur && value) cur.rules.push({ allow: key === 'allow', pattern: value });
  }
  const own = groups.filter((g) => g.agents.some((a) => a !== '*' && uaToken.includes(a)));
  const chosen = own.length ? own : groups.filter((g) => g.agents.includes('*'));
  return { rules: chosen.flatMap((g) => g.rules), sitemaps };
}

export function robotsAllows(rules, pathAndQuery) {
  let best = null;
  for (const r of rules) {
    const anchored = r.pattern.endsWith('$');
    const src = (anchored ? r.pattern.slice(0, -1) : r.pattern).split('*').map((p) => p.replace(/[.+?^${}()|[\]\\]/g, '\\$&')).join('.*');
    if (!new RegExp('^' + src + (anchored ? '$' : '')).test(pathAndQuery)) continue;
    if (!best || r.pattern.length > best.pattern.length || (r.pattern.length === best.pattern.length && r.allow)) best = r;
  }
  return best ? best.allow : true;
}

export class Net {
  constructor({ rateMs = 1500, retries = 3, backoffMs = 2000, timeoutMs = 30000, log = () => {} } = {}) {
    Object.assign(this, { rateMs, retries, backoffMs, timeoutMs, log });
    this.nextAt = new Map(); this.robots = new Map(); this.requests = 0;
  }

  /** Așteaptă până când gazda poate primi următoarea cerere (ritm per gazdă). */
  async throttle(host) {
    const now = Date.now(), at = Math.max(now, this.nextAt.get(host) ?? 0);
    this.nextAt.set(host, at + this.rateMs);
    if (at > now) await sleep(at - now);
  }

  /** O singură cerere GET (fără urmărirea redirecționărilor), cu reîncercări la erori de rețea / 429 / 5xx. */
  async get(url) {
    const host = new URL(url).host;
    for (let attempt = 0; ; attempt++) {
      await this.throttle(host);
      this.requests++;
      let res, err;
      try {
        const r = await fetch(url, { redirect: 'manual', headers: { 'user-agent': UA, accept: '*/*' }, signal: AbortSignal.timeout(this.timeoutMs) });
        res = { status: r.status, headers: Object.fromEntries(r.headers), body: Buffer.from(await r.arrayBuffer()) };
      } catch (e) { err = e; }
      const retryable = err || res.status === 429 || res.status >= 500;
      if (!retryable || attempt >= this.retries) { if (err) throw err; return res; }
      const retryAfter = Number(res?.headers['retry-after']) * 1000;
      const wait = Math.min(retryAfter > 0 ? retryAfter : this.backoffMs * 2 ** attempt, 120_000);
      this.log('warn', 'retry', { url, attempt: attempt + 1, status: res?.status ?? null, error: err ? String(err.cause?.code || err.message) : null, waitMs: wait });
      await sleep(wait);
    }
  }

  /** Urmărește redirecționările manual și înregistrează lanțul. `allow(url)` limitează gazdele urmărite. */
  async fetchChain(url, { allow = () => true, maxHops = 10 } = {}) {
    const chain = []; let cur = url;
    for (let hop = 0; hop <= maxHops; hop++) {
      let res;
      try { res = await this.get(cur); } catch (e) {
        return { chain, finalUrl: cur, status: null, headers: {}, body: Buffer.alloc(0), error: String(e.cause?.code || e.name + ': ' + e.message) };
      }
      const loc = res.status >= 300 && res.status < 400 && res.headers.location;
      let next = null;
      if (loc) { try { const u = new URL(loc, cur); u.hash = ''; next = u.href; } catch { /* Location invalid */ } }
      chain.push({ url: cur, status: res.status, location: loc || null });
      if (!next) return { chain, finalUrl: cur, ...res };
      if (!/^https?:/.test(next) || !allow(next)) return { chain, finalUrl: next, ...res, externalRedirect: true };
      if (chain.some((c) => c.url === next)) return { chain, finalUrl: next, ...res, error: 'buclă de redirecționare' };
      cur = next;
    }
    return { chain, finalUrl: cur, status: null, headers: {}, body: Buffer.alloc(0), error: 'prea multe redirecționări' };
  }

  /** robots.txt per origine (memorat). 4xx = fără restricții; 5xx / eroare = indisponibil → nu accesăm nimic. */
  async robotsFor(origin) {
    if (this.robots.has(origin)) return this.robots.get(origin);
    const r = await this.fetchChain(origin + '/robots.txt', { allow: (u) => new URL(u).host === new URL(origin).host });
    let info = { status: r.status, rules: [], sitemaps: [], blocked: false, unavailable: false };
    if (r.status === 200 && looksLikeChallenge(r.body)) info.blocked = true;
    else if (r.status === 200 && !/^\s*<(!doctype|html)/i.test(r.body.toString('utf8', 0, 200))) Object.assign(info, parseRobots(r.body.toString('utf8')));
    else if (r.error || r.status >= 500) info.unavailable = true;
    this.log('info', 'robots', { origin, status: r.status, rules: info.rules.length, sitemaps: info.sitemaps, blocked: info.blocked, unavailable: info.unavailable });
    this.robots.set(origin, info);
    return info;
  }

  async allowed(url) {
    const u = new URL(url), info = await this.robotsFor(u.origin);
    if (info.blocked || info.unavailable) return false;
    return robotsAllows(info.rules, u.pathname + u.search);
  }
}
