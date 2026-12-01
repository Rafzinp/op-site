/* card favourites: heart toggle, persisted in localStorage under one key (shared with the other card pages) */
(function(){var KEY='oslopack-wishlist',saved=[];
  try{var r=JSON.parse(localStorage.getItem(KEY)||'[]');if(Array.isArray(r))saved=r.filter(function(x){return typeof x==='string'})}catch(e){}
  document.querySelectorAll('[data-wish]').forEach(function(b){var id=b.getAttribute('data-wish'),t;
    b.setAttribute('aria-pressed',saved.indexOf(id)>-1?'true':'false');
    b.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();
      var on=b.getAttribute('aria-pressed')!=='true';b.setAttribute('aria-pressed',on?'true':'false');
      saved=saved.filter(function(x){return x!==id});if(on)saved.push(id);
      try{localStorage.setItem(KEY,JSON.stringify(saved))}catch(err){}
      if(on){b.classList.remove('pop');void b.offsetWidth;b.classList.add('pop');clearTimeout(t);t=setTimeout(function(){b.classList.remove('pop')},400)}})})})();
/* card add to cart: bag -> check, count updates through the request store */
document.querySelectorAll('[data-quick-add]').forEach(function(b){var lb=b.querySelector('.lb'),t;
  b.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();var api=window.opRequest;if(!api||!api.quickAdd)return;
    api.quickAdd(b.getAttribute('data-quick-add'),{name:b.dataset.name,price:b.dataset.price,img:b.dataset.img,sizes:(b.dataset.sizes||'').split('|').filter(Boolean)},b);
    b.classList.add('added');lb.textContent='Added to cart';
    clearTimeout(t);t=setTimeout(function(){b.classList.remove('added');lb.textContent='Add to cart'},1800)})});
