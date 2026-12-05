/* Homepage behaviour: motion, marquee, wishlist hearts, quick add. */
(function(){
var rm=matchMedia('(prefers-reduced-motion:reduce)').matches;
document.documentElement.dataset.ownReveal='1'; /* tells motion.js not to add a second reveal system */
/* text-swap on links and buttons that hold plain text */
document.querySelectorAll('.hd-nav a,.btn,.chips a>span:first-child,.fg li a').forEach(function(e){
  if(e.children.length||!e.textContent.trim())return;var t=e.textContent.trim().replace(/"/g,'&quot;');
  var host=e.closest('a,button');if(host&&!host.hasAttribute('aria-label'))host.setAttribute('aria-label',e.textContent.trim());
  e.innerHTML='<span class="ts" aria-hidden="true" data-t="'+t+'"><span>'+t+'</span></span>';
});
if(rm)return;
/* pause looping motion when out of view or tab hidden */
[document.querySelector('.hero'),document.querySelector('.mq')].forEach(function(el){if(!el)return;
  new IntersectionObserver(function(e){el.classList.toggle('off',!e[0].isIntersecting)}).observe(el)});
document.addEventListener('visibilitychange',function(){document.documentElement.classList.toggle('tab-hidden',document.hidden)});
/* marquee: pause button, plus hold while a finger is down */
(function(){var mq=document.querySelector('.mq'),b=document.querySelector('.mqb');if(!mq||!b)return;
  b.addEventListener('click',function(){var on=!mq.classList.contains('paused');mq.classList.toggle('paused',on);b.setAttribute('aria-pressed',on?'true':'false')});
  mq.addEventListener('pointerdown',function(e){if(e.pointerType==='touch')mq.classList.add('hold')});
  ['pointerup','pointercancel'].forEach(function(t){mq.addEventListener(t,function(){mq.classList.remove('hold')})});
})();
/* scroll reveals */
var sel='main section>*,.wc,.bl,.cg a,.np,.bx,.cc,footer .fh,.fg>div';
var els=document.querySelectorAll(sel),io=new IntersectionObserver(function(en){
  en.forEach(function(x){if(x.isIntersecting){x.target.classList.add('in');io.unobserve(x.target)}})
},{rootMargin:'0px 0px -8% 0px',threshold:.08});
els.forEach(function(e){var p=e.parentNode,i=[].indexOf.call(p.children,e);e.style.setProperty('--i',Math.min(i,6));e.classList.add('rv');io.observe(e)});
/* card favourites: heart toggle, persisted in localStorage under one key */
(function(){var KEY='oslopack-wishlist',saved=[];
  try{var r=JSON.parse(localStorage.getItem(KEY)||'[]');if(Array.isArray(r))saved=r.filter(function(x){return typeof x==='string'})}catch(e){}
  document.querySelectorAll('[data-wish]').forEach(function(b){var id=b.getAttribute('data-wish'),t;
    b.setAttribute('aria-pressed',saved.indexOf(id)>-1?'true':'false');
    b.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();
      var on=b.getAttribute('aria-pressed')!=='true';b.setAttribute('aria-pressed',on?'true':'false');
      saved=saved.filter(function(x){return x!==id});if(on)saved.push(id);
      try{localStorage.setItem(KEY,JSON.stringify(saved))}catch(err){}
      if(on){b.classList.remove('pop');void b.offsetWidth;b.classList.add('pop');clearTimeout(t);t=setTimeout(function(){b.classList.remove('pop')},400)}})})})();
/* product card CTA: plus -> check, label swap, count updates through the request store */
document.querySelectorAll('[data-quick-add]').forEach(function(b){var lb=b.querySelector('.lb'),t;
  b.addEventListener('click',function(){var api=window.opRequest;if(!api||!api.quickAdd)return;
    api.quickAdd(b.getAttribute('data-quick-add'),{name:b.dataset.name,price:b.dataset.price,img:b.dataset.img,sizes:(b.dataset.sizes||'').split('|').filter(Boolean)},b);b.classList.add('added');lb.textContent='Added to cart';
    clearTimeout(t);t=setTimeout(function(){b.classList.remove('added');lb.textContent='Add to cart'},1800)})});
/* fly-to-request: the product image arcs to the cart when an item is confirmed */
var src=null,last=0,cnt=document.querySelector('[data-request-count]'),prev=cnt?(+cnt.textContent||0):0;
document.addEventListener('click',function(e){var b=e.target.closest('.np [data-add]');if(b){src=b.closest('.np').querySelector('img');last=Date.now()}},true);
function fly(im){var cart=document.querySelector('.hd [data-open-request]');if(!cart||!im)return;
  var a=im.getBoundingClientRect(),c=cart.getBoundingClientRect(),el=im.cloneNode();
  el.removeAttribute('loading');el.style.cssText='position:fixed;z-index:300;pointer-events:none;margin:0;object-fit:contain;padding:'+getComputedStyle(im).padding+';left:'+a.left+'px;top:'+a.top+'px;width:'+a.width+'px;height:'+a.height+'px';
  document.body.appendChild(el);
  var dx=c.left+c.width/2-(a.left+a.width/2),dy=c.top+c.height/2-(a.top+a.height/2);
  var an=el.animate([{transform:'translate(0,0) scale(1)',opacity:1},{transform:'translate('+dx*.5+'px,'+(dy*.5-90)+'px) scale(.6)',opacity:1,offset:.5},{transform:'translate('+dx+'px,'+dy+'px) scale(.12)',opacity:.2}],{duration:750,easing:'cubic-bezier(.4,0,.2,1)'});
  an.onfinish=function(){el.remove();cart.animate([{transform:'scale(1)'},{transform:'scale(1.18)'},{transform:'scale(1)'}],{duration:350,easing:'ease-out'})};
}
if(cnt)new MutationObserver(function(){var n=+cnt.textContent||0;if(n>prev&&src&&Date.now()-last<120000){fly(src);src=null}prev=n}).observe(cnt,{childList:true,characterData:true,subtree:true});
/* characters follow the pointer (rAF-throttled) */
var h=document.querySelector('.hero'),q=0,mx=0,my=0;
if(h&&matchMedia('(pointer:fine)').matches){
  h.addEventListener('pointermove',function(e){var r=h.getBoundingClientRect();mx=(e.clientX-r.left)/r.width*2-1;my=(e.clientY-r.top)/r.height*2-1;
    if(!q)q=requestAnimationFrame(function(){h.style.setProperty('--mx',mx.toFixed(3));h.style.setProperty('--my',my.toFixed(3));q=0})});
  h.addEventListener('pointerleave',function(){h.style.setProperty('--mx',0);h.style.setProperty('--my',0)});
}
})();
