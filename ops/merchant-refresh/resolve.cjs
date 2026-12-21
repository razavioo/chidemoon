// Match only the reviewed dimensions, even if the seller changes its default.
function resolveOffer(i,p,r){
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
 const rules={'6702362:79716549':167,'22640347:93128539':2,'19705672:83357322':48,'21259191:84263271':2,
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
