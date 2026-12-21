const resolveOffer=require('./resolve.cjs');
﻿const fs=require('fs'),cp=require('child_process'),path=require('path');process.chdir(__dirname);
const ssh=(cmd,input)=>cp.execFileSync('ssh',['-o','BatchMode=yes','chidemoon-vps',cmd],{input,encoding:'utf8',timeout:300000});
let rows=JSON.parse(ssh('docker exec -i chidemoon-wordpress-1 php',fs.readFileSync('merchant-list.php'))),jobs=Object.entries(rows),out=[];
if(process.argv.includes('--digikala'))jobs=jobs.filter(([,i])=>i.provider==='digikala');
async function run(){while(jobs.length){
 let [id,i]=jobs.shift(), b=i.provider==='basalam',r={id,i};
 try{
 if(!/^\d+$/.test(i.product)||!['basalam','digikala'].includes(i.provider))throw Error('identity');
 let url=b?'https://core.basalam.com/v3/products/'+i.product:'https://api.digikala.com/product/v1/products/'+i.product+'/';
 let res=await fetch(url,{signal:AbortSignal.timeout(14000),redirect:'error'});if(!res.ok)throw Error('http'+res.status);
 let j=await res.json(),p=b?j:j.data.product;if(String(p.id)!==String(i.product))throw Error('id');
 const selected=resolveOffer(i,p,r);
 if(selected&&Array.isArray(p.variants)&&p.variants.length&&!p.variants.some(v=>v.id==selected)&&
 (b?p.vendor?.identifier?.toLowerCase()===i.store.toLowerCase():p.status==='marketable')){
 r.missing=true;r.time=new Date().toISOString();r.candidates=p.variants.map(v=>({id:v.id,color:v.color?.title||v.properties?.[0]?.value?.title,seller:v.seller?.title||i.store}));throw Error('missing variant')
 }
 if(b){
 if(p.vendor.identifier.toLowerCase()!==i.store.toLowerCase()||typeof p.is_available!=='boolean')throw Error('vendor');
 r.stock=p.is_available&&p.is_saleable;r.price=p.price;if(selected){let v=p.variants?.find(x=>x.id==selected);if(!v||typeof v.stock!=='number')throw Error('missing variant');r.stock=r.stock&&v.stock>0;r.price=v.price}
 }else{
 let v=selected?p.variants?.find(v=>v.id==selected):p.default_variant;
 if(p.status==='out_of_stock'){r.stock=false}else if(v&&['marketable','out_of_stock'].includes(v.status)){r.stock=v.status==='marketable';r.price=v.price?.selling_price}else throw Error('variant:'+p.status);
 }
 r.time=new Date().toISOString();
 }catch(e){r.error=e.message.slice(0,40)}
 out.push(r);if(out.length%50===0)console.log(out.length);await new Promise(ok=>setTimeout(ok,240))
}}

async function main(){
 if(process.argv.includes('--retry')){
 let old=JSON.parse(fs.readFileSync('latest.json'));out=old.filter(r=>!r.error&&typeof r.stock==='boolean'&&Date.now()-Date.parse(r.time)<1800000);let ids=new Set(out.map(x=>x.id));jobs=jobs.filter(([id])=>!ids.has(id))
 }
 await Promise.all([run(),run(),run(),run()]);
 fs.writeFileSync('latest.json',JSON.stringify(out));
 console.log(Object.entries(Object.groupBy(out,r=>r.error||String(r.stock))).map(([k,a])=>[k,a.length]));
 if(!process.argv.includes('--apply'))return;
 const src=fs.readFileSync('merchant-apply.php','utf8');let done=[];
 for(let n=0;n<out.length;n+=200){
 const payload=Buffer.from(JSON.stringify(out.slice(n,n+200))).toString('base64');
 let response=ssh('docker exec -i chidemoon-wordpress-1 php -d memory_limit=1024M',src.replace('__DATA__',payload));
 let start=response.indexOf('[');if(start<0)throw Error('missing report');
 console.log(response.slice(0,start));done.push(...JSON.parse(response.slice(start)));fs.writeFileSync('updated.json',JSON.stringify(done))
 }
 console.log('updated',done.length,'changed',done.filter(x=>x[1]!=x[2]).length)
}
main().catch(e=>{console.error(e.message.slice(0,160));process.exitCode=1})
