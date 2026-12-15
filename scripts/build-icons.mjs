// Genera api/resources/icons/tabler.php con los íconos Tabler (MIT) que usa la interfaz.
// Uso: node scripts/build-icons.mjs <dir de @tabler/icons/icons/outline> <nombres...>
import fs from 'node:fs';
import path from 'node:path';
const [dir, ...names] = process.argv.slice(2);
const out = ['<?php', '', '// Íconos Tabler (https://tabler.io/icons, licencia MIT). Generado por scripts/build-icons.mjs.', 'return ['];
for (const n of [...new Set(names)].sort()) {
  const f = path.join(dir, `${n}.svg`);
  if (!fs.existsSync(f)) { console.error('falta', n); continue; }
  const inner = fs.readFileSync(f, 'utf8').replace(/<!--.*?-->/gs, '').replace(/^[\s\S]*?<svg[^>]*>/, '').replace(/<\/svg>\s*$/, '')
    .replace(/<path stroke="none" d="M0 0h24v24H0z" fill="none"\s*\/>/, '').replace(/\s+/g, ' ').trim();
  out.push(`    '${n}' => '${inner.replace(/'/g, "\\'")}',`);
}
out.push('];', '');
fs.writeFileSync('api/resources/icons/tabler.php', out.join('\n'));
console.log('ok', names.length);
