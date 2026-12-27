const resolveOffer=require('./resolve.cjs');
const rows=JSON.parse(require('fs').readFileSync(0,'utf8')),jobs=Object.entries(rows).filter(([,i])=>i.provider==='digikala'),out=[];
async function run(){while(jobs.length){
 let [id,i]=jobs.shift(), b=i.provider==='basalam',r={id,i};
 try{
 if(!/^\d+$/.test(i.product)||!['basalam','digikala'].includes(i.provider))throw Error('identity');
 let url=b?'https://core.basalam.com/v3/products/'+i.product:'https://api.digikala.com/product/v1/products/'+i.product+'/';
 const options={signal:AbortSignal.timeout(14000),redirect:'manual'};
 let res=await fetch(url,options);
 // Keep the session local to one product and never follow a different URL.
 if(!b && res.status===307 && res.headers.get('location')===url){
   const cookie=res.headers.getSetCookie().find(value=>value.startsWith('digicdn_cookie='))?.split(';')[0];
   if(cookie){
     await res.body?.cancel();
     res=await fetch(url,{...options,headers:{cookie}});
   }
 }
 if(!res.ok)throw Error('http'+res.status);
 let j=await res.json(),p=b?j:j.data.product;
 if(!b && i.product==='21937653' && j.status===200 && p?.is_inactive===true &&
    p.id==null && !p.variants?.length && !p.default_variant){
  r.stock=false;r.time=new Date().toISOString();r.inactive=true;
 }else{
 if(String(p.id)!==String(i.product))throw Error('id');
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
 }
 }catch(e){r.error=e.message.slice(0,40)}
 out.push(r);
 if(out.length>=4 && out.every(x=>x.error&&!x.missing)){
   while(jobs.length){const [id]=jobs.shift();out.push({id,error:'service unavailable'})}
 }
 await new Promise(ok=>setTimeout(ok,350))
}}

Promise.all([run(),run(),run(),run()]).then(()=>process.stdout.write(JSON.stringify(out)))
