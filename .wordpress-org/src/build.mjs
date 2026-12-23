// Renders the WordPress.org icon and banner. Colors and fonts come from the bracket-v2 theme.
// BRACKET_THEME=<path to bracket-v2> node build.mjs   (needs Google Chrome; writes to ../out)
import { readFileSync, writeFileSync, mkdtempSync, rmSync } from 'fs';
import { execFileSync } from 'child_process';
import { join, resolve, dirname } from 'path';
import { fileURLToPath } from 'url';
import { tmpdir } from 'os';
export const here = dirname(fileURLToPath(import.meta.url));
export const out = resolve(here, '../out');
export const theme = process.env.BRACKET_THEME;
if (!theme) throw new Error('Set BRACKET_THEME to the path of the bracket-v2 theme');
const t = JSON.parse(readFileSync(join(theme, 'src/tokens.json')));
export const light = t.colors, dark = { ...t.colors, ...t.colorsDark };
const font = f => `url(data:font/woff2;base64,${readFileSync(join(theme, 'assets/fonts', f)).toString('base64')}) format('woff2')`;
export const fontCss = `@font-face{font-family:MTMono;src:${font('MT-mono-variable.woff2')};font-weight:100 900}@font-face{font-family:MT;src:${font('MT-variable.woff2')};font-weight:100 900}*{box-sizing:border-box;margin:0}`;
export function shoot(html, file, w, h, scale = 1, extra = []) {
  const dir = mkdtempSync(join(tmpdir(), 'bpo-')); const p = join(dir, 'p.html'); writeFileSync(p, html);
  execFileSync('/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', ['--headless=new', '--hide-scrollbars', `--user-data-dir=${dir}/u`, `--force-device-scale-factor=${scale}`, `--window-size=${w},${h}`, `--screenshot=${file}`, '--virtual-time-budget=4000', '--allow-file-access-from-files', ...extra, 'file://' + p], { stdio: 'ignore' });
  rmSync(dir, { recursive: true, force: true });
}
const r = (x, y, w, h, fill, extra = '') => `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="${fill}" ${extra}/>`;
// A list row: handle, bar, and a heavy bottom edge when raised
export function row(c, { x, y, w, h, bar, on, s, d, handle = d * 2.8, gap = 0 }) {
  const step = d * 1.8, hy = y + (h - (step * 2 + d)) / 2 - (on ? s * .5 : 0), hx = x + handle, col = on ? c.led : c['led-off'];
  let o = r(x + s / 2, y + s / 2, w - s, h - s, on ? c['panel-hover'] : c.panel, `stroke="${c.main}" stroke-width="${s}"`);
  if (on) o += r(x, y + h - s * 2.2, w, s * 2.2, c.main);
  for (let i = 0; i < 3; i++) for (let j = 0; j < 2; j++) o += r(hx + j * step, hy + i * step, d, d, col);
  const bh = d * 1.2; o += r(hx + step + d + d * 2.4, y + (h - bh) / 2 - (on ? s * .5 : 0), bar, bh, on ? c.main : c['led-off']);
  return o;
}
// Three rows, the middle one pulled out. Few and heavy parts: it has to read at 48px.
export function icon(c) {
  const s = 8, w = 160, h = 56;
  const plain = y => r(28 + s / 2, y + s / 2, w - s, h - s, c.panel, `stroke="${c.main}" stroke-width="${s}"`) + r(52, y + 23, 88, 10, c['led-off']);
  let on = r(68, 100, w, h + 4, c.main) + r(68 + s, 100 + s, w - s * 2, h - s * 2, c.led);
  for (let i = 0; i < 3; i++) for (let j = 0; j < 2; j++) on += r(90 + j * 13, 111 + i * 13, 8, 8, '#fff');
  on += r(126, 123, 76, 10, '#fff');
  return `<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256" viewBox="0 0 256 256">${r(0, 0, 256, 256, c.bg)}${plain(28)}${on}${plain(172)}</svg>`;
}
function banner(c) {
  const W = 1544, H = 500, rh = 70, g = 18, w = 312, bars = { a: 150, b: 96, k: 124, d: 172 };
  const list = (x, y0, order) => order.map((k, i) => row(c, { x, y: y0 + i * (rh + g), w, h: rh, bar: bars[k], on: k === 'k', s: 5, d: 9, handle: 26 })).join('');
  const y = (H - (rh * 4 + g * 3)) / 2 + 22, x1 = 804, x2 = x1 + w + 44;
  let dots = ''; for (let i = 0; i < 40; i++) for (let j = 0; j < 13; j++) { const X = 20 + i * 40, Y = 10 + j * 40; const behind = x => X > x - 12 && X < x + w + 12 && Y > y - 60 && Y < y + rh * 4 + g * 3 + 12; if (X > 770 && !behind(x1) && !behind(x2)) dots += `<circle cx="${X}" cy="${Y}" r="3.5" fill="${c['led-off']}"/>`; }
  return `<!doctype html><style>${fontCss}body{width:${W}px;height:${H}px;background:${c.bg};color:${c.main};position:relative;overflow:hidden}svg.s{position:absolute;inset:0}h1{position:absolute;left:62px;top:136px;font:500 104px/.94 MTMono;letter-spacing:-.065em}p{position:absolute;left:68px;top:372px;font:400 32px/1.3 MT;letter-spacing:-.01em;color:${c['text-soft']}}b{position:absolute;top:${y - 48}px;font:500 26px/1.2 MTMono;letter-spacing:-.04em}</style>
<svg class="s" width="${W}" height="${H}">${dots}${list(x1, y, ['a', 'b', 'k', 'd'])}${list(x2, y, ['k', 'd', 'a', 'b'])}</svg><b style="left:${x1}px">Summer</b><b style="left:${x2}px">Best sellers</b><h1>Bracket<br>Post Order</h1><p>A different post order in every category.</p>`;
}
if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const wrap = s => `<!doctype html><style>*{margin:0}svg{display:block;width:256px;height:256px}</style>${s}`;
  for (const [n, c] of Object.entries({ light, dark })) { writeFileSync(`${out}/icon-${n}.svg`, icon(c)); shoot(wrap(icon(c)), `${out}/icon-${n}-256.png`, 256, 256); shoot(banner(c), `${out}/banner-${n}.png`, 1544, 500); }
  // review sheet: how both look on the directory page
  const I = n => `<img src="file://${out}/icon-${n}-256.png"`; shoot(`<!doctype html><style>body{margin:30px;background:#fff;font:20px sans-serif}img{display:inline-block;margin:0 16px 16px 0;vertical-align:top}</style>${['light', 'dark'].map(n => `<img src="file://${out}/banner-${n}.png" width="945"><br>${I(n)} width=256>${I(n)} width=96>${I(n)} width=48><br>`).join('')}`, `${out}/_review.png`, 1010, 1260);
}
