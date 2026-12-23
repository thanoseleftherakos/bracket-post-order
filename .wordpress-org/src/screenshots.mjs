// Captures the real plugin UI from a demo site and frames it in Bracket's style.
// BRACKET_THEME=<path to bracket-v2> PUPPETEER=<path to puppeteer-core> SITE=http://localhost:8899 node screenshots.mjs
import { createRequire } from 'module';
import { readFileSync } from 'fs';
import { out, light as c, fontCss, shoot } from './build.mjs';
const pp = createRequire(import.meta.url)(process.env.PUPPETEER), site = process.env.SITE;
const b = await pp.launch({ executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true });
const wait = ms => new Promise(r => setTimeout(r, ms));
async function ui(path, { w = 1240, h = 700, act, clip } = {}) {
  const p = await b.newPage(); await p.setViewport({ width: w, height: h, deviceScaleFactor: 2 });
  await p.goto(site + path, { waitUntil: 'networkidle0' }); await p.evaluate(() => document.activeElement.blur());
  if (act) await act(p); const o = { encoding: 'base64' };
  if (clip) o.clip = await p.evaluate(clip);
  const d = await p.screenshot(o); await p.close(); return 'data:image/png;base64,' + d;
}
// Drag a row to the place of another one, with the real mouse events
const drag = (from, to, drop) => async p => {
  const [a, z] = await p.$$eval('#the-list > tr', (e, f, t) => [f, t].map(n => e[n - 1].getBoundingClientRect().toJSON()), from, to);
  const x = a.right - 24, y = a.top + 14, dy = z.top - a.top + (drop ? 0 : 7);
  await p.mouse.move(x, y); await p.mouse.down(); for (let i = 1; i <= 25; i++) { await p.mouse.move(x, y + dy * i / 25); await wait(15); }
  if (drop) { await p.mouse.up(); await p.mouse.move(5, 540); await wait(2600); } else await wait(400);
};
const frame = (n, title, body) => shoot(`<!doctype html><style>${fontCss}body{width:1600px;height:1000px;background:${c.bg} radial-gradient(circle,${c['led-off']} 2.6px,transparent 3px) 0 0/40px 40px;overflow:hidden;color:${c.main}}h1{height:160px;padding:0 60px;display:flex;align-items:center;background:${c.bg};border-bottom:3px solid ${c.main};font:500 50px/1 MTMono;letter-spacing:-.055em}.a{height:840px;display:flex;gap:40px;align-items:center;justify-content:center}.w{border:4px solid ${c.main};border-bottom-width:12px;background:#f0f0f1}.w img{display:block;width:100%}.w b{display:flex;align-items:center;gap:14px;padding:16px 20px;border-bottom:3px solid ${c.main};background:${c.panel};font:500 26px/1.2 MTMono;letter-spacing:-.04em}.w b:before{content:"";width:12px;height:12px;border-radius:50%;background:${c.led}}</style><h1>${title}</h1><div class=a>${body}</div>`, `${out}/screenshot-${n}.png`, 1600, 1000);
const win = (img, w, label = '') => `<div class=w style="width:${w}px">${label && `<b>${label}</b>`}<img src="${img}"></div>`;
// The list on its own, with one product marked to compare its place
const table = () => {
  document.querySelectorAll('.column-date,.column-taxonomy-collection,.tablenav,.check-column').forEach(e => e.style.display = 'none');
  const t = document.querySelector('.wp-list-table'); t.style.width = '440px';
  const m = [...document.querySelectorAll('.row-title')].find(e => e.textContent === 'Straw Hat').closest('tr'); m.style.cssText = 'outline:3px solid #8b20f6;outline-offset:-3px';
  const r = t.getBoundingClientRect(); return { x: r.x + 1, y: r.y + scrollY + 1, width: r.width - 2, height: r.height - document.querySelector('tfoot').offsetHeight - 2 };
};
const terms = () => { const r = document.querySelector('#col-right').getBoundingClientRect(); return { x: r.x - 12, y: r.y - 54, width: r.width + 24, height: (r.width + 24) * .56 }; };
const only = (process.argv[2] || '123456').split('');
const P = '/wp-admin/edit.php?post_type=product', T = '/wp-admin/edit-tags.php?taxonomy=collection&post_type=product', view = { w: 960, h: 540 };
if (only.includes('1')) frame(1, 'A different post order in every category', win(await ui(P + '&collection=summer', { clip: table }), 700, 'Summer') + win(await ui(P + '&collection=best-sellers', { clip: table }), 700, 'Best Sellers'));
if (only.includes('2')) frame(2, 'Reorder posts from any category', win(await ui(T, { w: 1500, act: async p => { await p.addStyleTag({ content: '.column-description{display:none}#the-list > tr:first-child .bracket_po_reorder a{outline:2px solid #8b20f6;outline-offset:3px}' }); const h = await p.$('#the-list > tr:first-child .row-title'); await h.hover(); await wait(200); await p.hover('.bracket_po_reorder a'); await wait(200); }, clip: terms }), 1300));
if (only.includes('3')) frame(3, 'Drag and drop in the lists you already use', win(await ui(P + '&collection=summer', { ...view, act: drag(4, 2) }), 1330));
if (only.includes('4')) frame(4, 'Undo right after you drag', win(await ui(P, { ...view, act: drag(1, 3, true) }), 1330));
if (only.includes('5')) frame(5, 'Put the categories themselves in order', win(await ui(T, { w: 1500, act: drag(5, 2), clip: terms }), 1300));
if (only.includes('6')) frame(6, 'Choose what to reorder', win(await ui('/wp-admin/options-general.php?page=bracket-post-order', { w: 1240, h: 715 }), 1330));
await b.close();
shoot(`<style>body{margin:0;display:grid;grid-template-columns:1fr 1fr;gap:12px;background:#888}img{width:100%}</style>${[1, 2, 3, 4, 5, 6].map(i => `<img src="file://${out}/screenshot-${i}.png">`).join('')}`, `${out}/_shots.png`, 1500, 1440);
