var mc=document.modelContext||navigator.modelContext;
if(!mc||typeof mc.registerTool!=='function')return;
var txt=function(o){return{content:[{type:'text',text:typeof o==='string'?o:JSON.stringify(o,null,2)}]};};
var md=function(o,u){if(c.md)o.markdown=u.replace(/\/$/,'')+'.md';return o;};
try{
if(c.tools.info)mc.registerTool({name:c.tools.info.name,description:c.tools.info.description,inputSchema:{type:'object',properties:{}},annotations:{readOnlyHint:true},execute:async function(){return txt(c.info);}});
if(c.tools.search)mc.registerTool({name:c.tools.search.name,description:c.tools.search.description,inputSchema:{type:'object',properties:{query:{type:'string',description:c.tools.search.param}},required:['query']},annotations:{readOnlyHint:true},execute:async function(a){
var u=new URL(c.api,location.href);u.searchParams.set('per_page','5');u.searchParams.set('search',(a&&a.query)||'');
var r=await fetch(u);if(!r.ok)return txt('Search failed (HTTP '+r.status+').');
var items=(await r.json()).map(function(p){
if(!c.woo)return md({title:p.title,url:p.url},p.url);
var e=document.createElement('textarea');e.innerHTML=p.name;var pr=p.prices||null;
var v=pr?Number(pr.price)/Math.pow(10,pr.currency_minor_unit||0):null;
var o={name:e.value};if(c.ils)o.price_ils=v;else{o.price=v;o.currency=pr?pr.currency_code:null;}
o.in_stock=p.is_in_stock;o.url=p.permalink;return md(o,p.permalink);});
return txt(items.length?items:'No results.');}});
}catch(e){}
