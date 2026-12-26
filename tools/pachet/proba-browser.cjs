/*
 * Parcurge instalatorul într-un browser real (Chromium, prin Playwright), cu JavaScript activ:
 * verifică proba de rescriere a adreselor, înaintarea automată a loturilor și antetele de securitate (CSP cu nonce).
 * Este apelat de tools/pachet/proba-instalare.sh; primește datele prin variabile de mediu.
 */
const { chromium } = require('playwright');

(async () => {
  const { URL_INSTALARE, TOKEN, DB_NUME, DB_UTILIZATOR, DB_PAROLA, ADMIN_EMAIL, ADMIN_PAROLA, CAPTURI } = process.env;
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1100, height: 900 } });
  const eroriConsola = [];
  page.on('console', (m) => { if (m.type() === 'error') eroriConsola.push(m.text()); });
  page.on('pageerror', (e) => eroriConsola.push(String(e)));
  page.on('response', (r) => { if (r.status() >= 400) console.log('Răspuns HTTP', r.status(), 'pentru', r.url().replace(/^https?:\/\/[^/]+/, '')); });
  const captura = (nume) => page.screenshot({ path: `${CAPTURI}/${nume}.png`, fullPage: true });
  const continua = () => Promise.all([page.waitForNavigation(), page.click('button[type=submit]:not(.secundar)')]);

  const raspuns = await page.goto(URL_INSTALARE + '/install.php');
  console.log('CSP:', raspuns.headers()['content-security-policy']);
  await captura('01-token');
  await page.fill('input[name=token]', TOKEN);
  await continua();
  await page.waitForFunction(() => !document.getElementById('rescriere').textContent.includes('se verifică'), null, { timeout: 5000 });
  console.log('Rescriere:', (await page.textContent('#rescriere')).trim());
  console.log('Valoarea trimisă de formular:', await page.inputValue('#rescriere-camp'));
  await captura('02-verificari');
  await continua();
  await captura('03-adresa');
  await continua();
  await page.fill('input[name=gazda]', '127.0.0.1');
  await page.fill('input[name=nume]', DB_NUME);
  await page.fill('input[name=utilizator]', DB_UTILIZATOR);
  await page.fill('input[name=parola]', DB_PAROLA);
  await captura('04-baza-de-date');
  await continua();
  // SMTP completat cu un server care nu răspunde: instalatorul avertizează, dar nu blochează instalarea.
  await page.check('input[name=activ]');
  await page.fill('input[name=gazda]', '127.0.0.1');
  await page.fill('input[name=port]', '9');
  await page.selectOption('select[name=securitate]', 'tls');
  await page.fill('input[name=utilizator]', 'contact@example.test');
  await page.fill('input[name=parola]', process.env.SMTP_PAROLA);
  await page.fill('input[name=expeditor]', 'contact@example.test');
  await captura('05-smtp');
  await continua();
  console.log('Mesaj după pasul SMTP:', (await page.textContent('p.atentie, p.ok')).trim());
  await page.fill('input[name=nume]', 'Administrator Probă');
  await page.fill('input[name=email]', ADMIN_EMAIL);
  await page.fill('input[name=parola]', ADMIN_PAROLA);
  await page.fill('input[name=parola2]', ADMIN_PAROLA);
  await captura('06-administrator');
  await continua();
  await captura('07-import');
  await continua();
  await captura('08-rezumat');
  await continua();
  await captura('09-instalare-in-curs');
  // De aici pagina înaintează singură (JavaScript), lot cu lot, până la pagina finală.
  await page.waitForFunction(() => document.querySelector('h1') && document.querySelector('h1').textContent.includes('Instalare finalizată'), null, { timeout: 60000 });
  console.log('Titlu final:', (await page.textContent('h1')).trim());
  console.log('Linia cron afișată:', (await page.textContent('pre')).trim());
  await captura('10-finalizat');
  const eroriInstalare = eroriConsola.length;
  console.log('Erori în consola browserului pe parcursul instalării:', eroriInstalare ? eroriConsola.join(' | ') : 'niciuna');
  const dupa = await page.goto(URL_INSTALARE + '/install.php');
  console.log('Reîncărcarea install.php după instalare: HTTP', dupa.status());
  await captura('11-acces-repetat');
  await browser.close();
  process.exit(eroriInstalare || dupa.status() !== 404 ? 1 : 0);
})().catch((e) => { console.error('EȘEC:', e.message); process.exit(1); });
