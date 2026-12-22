/* Small QR code generator (text up to about 330 characters, medium error correction).
   qrSvg(text) returns an <svg> string. Used for the UPI payment code. */
function qrMatrix(text) {
  const data = [...new TextEncoder().encode(text)];
  // per version: [error-correction bytes per block, then pairs of block count and data bytes]
  const V = [, [10,1,16], [16,1,28], [26,1,44], [18,2,32], [24,2,43], [16,4,27], [18,4,31], [22,2,38,2,39], [22,3,36,2,37], [26,4,43,1,44], [30,1,50,4,51], [22,6,36,2,37], [22,8,37,1,38]];
  const cap = v => v[1] * v[2] + (v[3] || 0) * (v[4] || 0);
  let ver = 1;
  while (ver < V.length && cap(V[ver]) < data.length + (ver < 10 ? 2 : 3)) ver++;
  if (ver === V.length) throw new Error('Text is too long for a QR code');
  const spec = V[ver], total = cap(spec), size = 17 + ver * 4;

  // data bits: byte mode, length, data, padding
  const bits = [], put = (val, n) => { for (let i = n - 1; i >= 0; i--) bits.push((val >> i) & 1); };
  put(4, 4); put(data.length, ver < 10 ? 8 : 16); data.forEach(b => put(b, 8));
  for (let i = 0; i < 4 && bits.length < total * 8; i++) bits.push(0);
  while (bits.length % 8) bits.push(0);
  const bytes = [];
  for (let i = 0; i < bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8).join(''), 2));
  for (let pad = 0xEC; bytes.length < total; pad ^= 0xFD) bytes.push(pad);

  // Reed-Solomon error correction
  const mul = (a, b) => { let r = 0; for (; b; b >>= 1) { if (b & 1) r ^= a; a <<= 1; if (a & 256) a ^= 0x11D; } return r; };
  let gen = [1];
  for (let i = 0, root = 1; i < spec[0]; i++, root = mul(root, 2)) {
    const next = [...gen, 0];
    gen.forEach((g, j) => { next[j + 1] ^= mul(g, root); });
    gen = next;
  }
  const blocks = [];
  let at = 0;
  for (let g = 1; g < spec.length; g += 2) for (let b = 0; b < spec[g]; b++) {
    const d = bytes.slice(at, at += spec[g + 1]), rem = [...d, ...Array(spec[0]).fill(0)];
    for (let i = 0; i < d.length; i++) { const f = rem[i]; if (f) gen.forEach((x, j) => { rem[i + j] ^= mul(x, f); }); }
    blocks.push([d, rem.slice(d.length)]);
  }
  const out = [];
  for (const part of [0, 1]) for (let i = 0; i < 60; i++) blocks.forEach(b => { if (i < b[part].length) out.push(b[part][i]); });

  // fixed patterns
  const m = Array.from({ length: size }, () => Array(size).fill(0)), fixed = m.map(r => r.slice());
  const set = (r, c, v) => { if (r >= 0 && c >= 0 && r < size && c < size) { m[r][c] = v ? 1 : 0; fixed[r][c] = 1; } };
  for (let i = 0; i < size; i++) { set(6, i, i % 2 === 0); set(i, 6, i % 2 === 0); }
  for (const [r0, c0] of [[3, 3], [3, size - 4], [size - 4, 3]])
    for (let r = -4; r <= 4; r++) for (let c = -4; c <= 4; c++) { const d = Math.max(Math.abs(r), Math.abs(c)); set(r0 + r, c0 + c, d !== 2 && d !== 4); }
  const al = ver === 1 ? [] : ver < 7 ? [6, 10 + ver * 4] : [6, 8 + ver * 2, 10 + ver * 4], end = al.length - 1;
  al.forEach((r0, i) => al.forEach((c0, j) => {
    if ((i === 0 && (j === 0 || j === end)) || (i === end && j === 0)) return;
    for (let r = -2; r <= 2; r++) for (let c = -2; c <= 2; c++) set(r0 + r, c0 + c, Math.max(Math.abs(r), Math.abs(c)) !== 1);
  }));
  if (ver >= 7) {
    let x = ver; for (let i = 0; i < 12; i++) x = (x << 1) ^ ((x >> 11) * 0x1F25);
    const info = ver << 12 | x;
    for (let i = 0; i < 18; i++) { const b = info >> i & 1, r = Math.floor(i / 3), c = size - 11 + i % 3; set(r, c, b); set(c, r, b); }
  }
  const format = mask => {
    let x = mask; for (let i = 0; i < 10; i++) x = (x << 1) ^ ((x >> 9) * 0x537); // level M is 00
    const f = (mask << 10 | x) ^ 0x5412, b = i => f >> i & 1;
    for (let i = 0; i < 6; i++) set(i, 8, b(i));
    set(7, 8, b(6)); set(8, 8, b(7)); set(8, 7, b(8));
    for (let i = 9; i < 15; i++) set(8, 14 - i, b(i));
    for (let i = 0; i < 8; i++) set(8, size - 1 - i, b(i));
    for (let i = 8; i < 15; i++) set(size - 15 + i, 8, b(i));
    set(size - 8, 8, 1);
  };
  format(0);

  // data, zig-zag from the bottom right
  let n = 0;
  for (let right = size - 1; right >= 1; right -= 2) {
    if (right === 6) right = 5;
    for (let v = 0; v < size; v++) for (let j = 0; j < 2; j++) {
      const c = right - j, r = ((right + 1) & 2) === 0 ? size - 1 - v : v;
      if (!fixed[r][c] && n < out.length * 8) { m[r][c] = out[n >> 3] >> (7 - (n & 7)) & 1; n++; }
    }
  }

  // pick the mask that is easiest to scan
  const masks = [(r, c) => (r + c) % 2, r => r % 2, (r, c) => c % 3, (r, c) => (r + c) % 3, (r, c) => (Math.floor(r / 2) + Math.floor(c / 3)) % 2,
    (r, c) => r * c % 2 + r * c % 3, (r, c) => (r * c % 2 + r * c % 3) % 2, (r, c) => ((r + c) % 2 + r * c % 3) % 2];
  const flip = k => m.forEach((row, r) => row.forEach((_, c) => { if (!fixed[r][c] && masks[k](r, c) === 0) row[c] ^= 1; }));
  const score = () => {
    let s = 0, dark = 0;
    for (const g of [m, m[0].map((_, c) => m.map(row => row[c]))]) for (const row of g) {
      const str = row.join('');
      for (const run of str.match(/0+|1+/g)) if (run.length >= 5) s += run.length - 2;
      s += 40 * (str.match(/(?=00001011101|10111010000)/g) || []).length;
    }
    for (let r = 0; r < size; r++) for (let c = 0; c < size; c++) { dark += m[r][c]; if (r && c && m[r][c] === m[r - 1][c] && m[r][c] === m[r][c - 1] && m[r][c] === m[r - 1][c - 1]) s += 3; }
    return s + 10 * Math.floor(Math.abs(dark * 20 / (size * size) - 10));
  };
  let best = 0, low = Infinity;
  for (let k = 0; k < 8; k++) { flip(k); format(k); const s = score(); if (s < low) { low = s; best = k; } flip(k); }
  flip(best); format(best);
  return m;
}

function qrSvg(text) {
  const m = qrMatrix(text), n = m.length + 8;
  let d = '';
  m.forEach((row, r) => row.forEach((v, c) => { if (v) d += `M${c + 4} ${r + 4}h1v1h-1z`; }));
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${n} ${n}" shape-rendering="crispEdges" role="img" aria-label="Payment QR code"><path fill="#fff" d="M0 0h${n}v${n}H0z"/><path d="${d}"/></svg>`;
}
