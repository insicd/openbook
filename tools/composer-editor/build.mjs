import { build } from 'esbuild';
import { readFileSync, readdirSync, writeFileSync } from 'node:fs';

const dir = '../../public/assets/vendor/composer';
const result = await build({
    entryPoints: ['editor.js'], bundle: true, minify: true, metafile: true,
    outfile: dir + '/editor.min.js', target: 'es2020',
});
const packages = new Set(Object.keys(result.metafile.inputs)
    .filter(path => path.startsWith('node_modules/')).map(path => path.split('/')[1]));
const notices = [...packages].sort().map(name => {
    const path = 'node_modules/' + name;
    const license = readdirSync(path).find(file => /^licen[cs]e/i.test(file));
    return name + '\n' + readFileSync(path + '/' + license, 'utf8').trim();
});
writeFileSync(dir + '/LICENSES.txt', notices.join('\n\n') + '\n');
