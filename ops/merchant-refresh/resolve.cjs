// Match only the reviewed dimensions, even if the seller changes its default.
function resolveOffer(i,p,r){
 // Reviewed single-model listings. The photo is illustrative; only colour may vary.
 const models={
  '21099420:76526255':'کرم روشن','22326504:81989199':'سفید',
  '11401577:40326016':null,'20676816:84915611':null,
  '20619229:82791549':null,'15894908:54827963':null
 };
 const key=i.product+':'+i.variant;
 if(i.provider==='digikala' && Object.hasOwn(models,key) && String(p.id)===i.product &&
    p.status==='marketable' && Array.isArray(p.variants)){
  const valid=p.variants.filter(v=>!v.size && v.color?.title && v.status==='marketable' &&
    v.seller?.title && Number.isSafeInteger(v.id) && v.id>0 &&
    Number.isSafeInteger(v.price?.selling_price) && v.price.selling_price>0);
  const original=valid.find(v=>String(v.id)===i.variant);
  const options=valid.filter(v=>!models[key] || v.color.title===models[key]);
  const match=original || options.find(v=>v.id===p.default_variant?.id) ||
    options.sort((a,b)=>a.price.selling_price-b.price.selling_price || a.id-b.id)[0];
  if(match){
   r.seller=match.seller.title;
   r.selected=String(match.id);
   r.color=match.color.title;
   return r.selected;
  }
  if(p.variants.some(v=>String(v.id)===i.variant))throw Error('invalid offer');
  return i.variant;
 }
 const size={'22588824:83073744':105744,'16004971:62994333':105922}[i.product+':'+i.variant];
 if(size && i.provider==='digikala'){
  const options=(p.variants||[]).filter(v=>v.size?.id===size && !v.color && v.status==='marketable' &&
    v.seller?.title && Number.isSafeInteger(v.id) && v.price?.selling_price>0);
  const offer=options.find(v=>v.id===p.default_variant?.id)||options[0];
  if(!offer){
   if(p.status==='out_of_stock')return i.variant;
   if(p.status==='marketable' && p.variants.length && !p.variants.some(v=>v.id==i.variant)){
    r.missing=true;
    r.time=new Date().toISOString();
    r.candidates=p.variants.map(v=>({id:v.id,size:v.size?.title,seller:v.seller?.title}));
   }
   throw Error('reviewed dimensions unavailable');
  }
  r.selected=String(offer.id);
  r.seller=offer.seller.title;
  r.dimensions=offer.size.title;
  return r.selected;
 }
 const rules={'22008635:80383837':16,'6702362:79716549':167,'22640347:93128539':2,'19705672:83357322':48,'21259191:84263271':2,
  '22670913:83483235':84,'5490209:83606599':167,'52448769:55422553':30400};
 const color=rules[i.product+':'+i.variant];
 if(!color || !Array.isArray(p.variants))return i.variant;
 const b=i.provider==='basalam';
 const matches=p.variants.filter(v=>b?
  v.properties?.length===1 && v.properties[0].property.id===1 && v.properties[0].value.id===color && v.stock>0:
  !v.size && v.color?.id===color && v.status==='marketable' && v.seller?.title && v.price?.selling_price>0);
 const v=matches.find(x=>x.id==i.variant)||matches.find(x=>x.id===p.default_variant?.id)||matches[0];
 if(!v || !Number.isSafeInteger(v.id))return i.variant;
 r.selected=String(v.id);
 if(!b)r.seller=v.seller.title;
 if(i.product==='6702362' && !b)r.dimensions=v.color.title;
 return r.selected;
}
module.exports=resolveOffer;
