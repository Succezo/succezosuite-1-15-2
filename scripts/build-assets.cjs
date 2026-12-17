const fs = require('node:fs');
fs.mkdirSync('js/vendor', {recursive:true});
fs.copyFileSync('node_modules/web-vitals/dist/web-vitals.js', 'js/vendor/web-vitals.js');
fs.copyFileSync('node_modules/web-vitals/LICENSE', 'js/vendor/web-vitals.LICENSE');
fs.mkdirSync('assets/fontawesome/css', {recursive:true});
fs.writeFileSync('assets/fontawesome/css/all.min.css', fs.readFileSync('node_modules/@fortawesome/fontawesome-free/css/all.min.css', 'utf8').replaceAll('font-display:block','font-display:swap'));
fs.copyFileSync('node_modules/@fortawesome/fontawesome-free/LICENSE.txt', 'assets/fontawesome/LICENSE.txt');
fs.cpSync('node_modules/@fortawesome/fontawesome-free/webfonts', 'assets/fontawesome/webfonts', {recursive:true});
