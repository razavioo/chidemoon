/** Build from repository root with esbuild 0.28.2 and postcss 8.5.26. */
const fs = require('node:fs'), crypto = require('node:crypto');
const postcss = require('postcss'), esbuild = require('esbuild');
const base = 'plugins/chidemoon-core/assets/';
const manifest = {};
for (const name of ['public-design','compare','category-navigation','desktop-navigation','look-detail','look-views','look-feedback']) {
 for (const ext of ['css','js']) {
  const file = ext+'/'+name+'.'+ext;
  if (!fs.existsSync(base+file)) continue;
  const source = fs.readFileSync(base+file,'utf8').replace(/\r\n/g,'\n');
  manifest[file] = crypto.createHash('sha256').update(source).digest('hex');
  const pages = file==='css/public-design.css' ? ['home','product','search','other'] : [''];
  for (const page of pages) {
   let input=source;
   if(ext==='css') {
    const ast=postcss.parse(source);
    const duplicates=new WeakMap();
    ast.walkRules(rule=>{
     if(page) {
      const selectors=rule.selectors.filter(s=>{
       const match=/^body\.(home|single-product|search)(?![\w-])/.exec(s);
       return !match || match[1]===(page==='product'?'single-product':page);
      });
      if(!selectors.length) return rule.remove();
      if(selectors.length!==rule.selectors.length) rule.selectors=selectors;
     }
     // Keep the last identical rule in the same media/layer context.
     if(!duplicates.has(rule.parent)) duplicates.set(rule.parent,new Map());
     const rules=duplicates.get(rule.parent), key=rule.toString();
     rules.get(key)?.remove();
     rules.set(key,rule);
    });
    input=ast.toString();
   }
   const result=esbuild.transformSync(input,{loader:ext,minifyWhitespace:true,legalComments:'inline',charset:'utf8'});
   fs.writeFileSync(base+ext+'/'+name+(page?'.'+page:'')+'.min.'+ext,result.code);
  }
 }
}
fs.writeFileSync(base+'optimized.json',JSON.stringify(manifest,null,2)+'\n');
