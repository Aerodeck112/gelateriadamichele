// Semnalarea resturilor de șablon / text demo. Tot ce e semnalat NU se publică automat.
export const REVIEW_LABEL = 'de revizuit — nu se publică automat';

const RULES = [
  ['email-sablon', /\b[\w.+-]+@(website|example|domain|yourdomain|yoursite|yourwebsite|company|email|mail|test|demo|sitename)\.(com|org|net|ro)\b/i, 'adresă de e-mail de șablon'],
  ['lorem-ipsum', /lorem ipsum|dolor sit amet|consectetur adipisc/i, 'text de umplutură (Lorem ipsum)'],
  ['text-demo', /\b(your (content|text|title|heading|company|business|website|address|name|email|phone)( name| goes)?|click here to (edit|add)|add your (text|content|heading)|sample page|hello world!|just another wordpress site|this is an example page|edit or delete (it|this)|insert your|demo content|placeholder text|theme by|powered by wordpress|proudly powered)\b/i, 'text demo în engleză'],
  ['contact-demo', /\b(123 (main|demo|fake|street|your)|\+?1?[\s(-]*555[\s)-]+\d{3,4}|\(?123\)?[\s-]456[\s-]7890|000[\s-]000[\s-]0000)\b/i, 'date de contact demo'],
];
const EN_STOP = new Set(['the', 'and', 'with', 'your', 'our', 'for', 'this', 'that', 'is', 'are', 'of', 'to', 'we', 'you', 'from', 'have', 'will', 'can', 'their', 'was', 'were', 'which', 'has']);
const MEDIA_HINT = /(placeholder|dummy|demo[-_]|[-_]demo|sample[-_]|lorem|unsplash|pexels|shutterstock|istock|freepik|depositphotos|stock[-_]photo)/i;

/** @returns {{rule:string, reason:string}[]} */
export function flagText(text) {
  const t = String(text || ''); const flags = [];
  for (const [rule, re, reason] of RULES) if (re.test(t)) flags.push({ rule, reason });
  const words = t.toLowerCase().match(/[a-zăâîșşțţ']+/g) || [];
  if (words.length >= 6 && !flags.some((f) => f.rule === 'text-demo')) {
    const en = words.filter((w) => EN_STOP.has(w)).length;
    if (en >= 3 && en / words.length >= 0.2) flags.push({ rule: 'text-engleza', reason: 'text în engleză – posibil demo din șablon' });
  }
  return flags;
}

export function flagMediaUrl(url) {
  let name = url; try { name = decodeURIComponent(new URL(url).pathname); } catch { /* păstrăm textul brut */ }
  return MEDIA_HINT.test(name) ? [{ rule: 'media-demo', reason: 'nume de fișier tipic pentru imagini demo / stock' }] : [];
}

export const blockText = (b) => (b.type === 'list' ? b.items.join(' • ') : b.text ?? b.alt ?? '');
