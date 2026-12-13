import {readFileSync,writeFileSync,mkdirSync} from 'node:fs';
const dir='arkan-gpt-products';
const messages=new Set();
for(const file of ['admin.php',dir+'.php']){
 const code=readFileSync(dir+'/'+file,'utf8');
 for (const m of code.matchAll(/(?:esc_html__|esc_attr__|__)\('([^']*)',\s*'arkan-gpt-products'\)/g)) messages.add(m[1]);
}
mkdirSync(dir+'/languages',{recursive:true});
const header=['msgid ""','msgstr ""', ...['Project-Id-Version: ChatGPT Product Feed for WooCommerce 1.1.1','Content-Type: text/plain; charset=UTF-8','Content-Transfer-Encoding: 8bit','MIME-Version: 1.0','X-Domain: arkan-gpt-products'].map(s=>JSON.stringify(s+'\n'))];
const entries=[...messages].sort().map(s=>'msgid '+JSON.stringify(s)+'\nmsgstr ""');
writeFileSync(dir+'/languages/'+dir+'.pot',header.join('\n')+'\n\n'+entries.join('\n\n')+'\n');
console.log(messages.size+' strings');
