<main id="main">
<h1 class="vh">Search products</h1>
<div style="position:relative;min-height:570px;background:rgba(16,27,60,.42)"><div class="pc2" style="position:absolute;left:82px;right:82px;top:0;background:#fff;border-radius:0 0 24px 24px;box-shadow:0 24px 60px rgba(16,27,60,.22);padding:26px 32px 22px">
<div class="sb"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input id="q" type="search" name="q" placeholder="Search products" aria-label="Search products" autocomplete="off" aria-controls="rl"><a class="mono" href="/index.html">Close</a></div>
<div class="sg g g-wide" style="display:grid;--cols:230px 1fr;gap:44px;margin-top:22px"><div><span class="mono">Categories</span><div style="margin-top:8px"><a class="cr" href="/products.html"><span>Paper cups</span><em>9</em></a><a class="cr" href="/products.html"><span>Kraft products</span><em>8</em></a><a class="cr" href="/products.html"><span>Eco bagasse</span><em>3</em></a><a class="cr" href="/products.html"><span>Wrap &amp; paper bags</span><em>4</em></a></div>
<span class="mono" style="display:block;margin-top:18px">Popular searches</span><div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px"><a class="chip" href="/products.html">paper cup 8 oz</a><a class="chip" href="/products.html">pizza box</a><a class="chip" href="/products.html">bagasse</a><a class="chip" href="/request-for-quote.html">custom print</a></div></div>
<div><span class="mono" id="cnt">Products · 4 results</span><div id="rl" style="margin-top:10px"><div class="rs"><a href="/product.html" class="t"><img alt="Brown ripple wall hot coffee cup" src="/assets/img/doop/s42i_1wWn0.webp"></a><a href="/product.html"><h4>Brown ripple wall hot coffee cup</h4><p>Kraft · 4 oz, 8 oz</p></a><b>QAR 165</b><button class="add" data-add="cup">+ Add to request</button></div><div class="rs"><a href="/product.html" class="t"><img alt="Black ripple wall hot coffee cup" src="/assets/img/doop/OuKY4kor4N.webp"></a><a href="/product.html"><h4>Black ripple wall hot coffee cup</h4><p>Paper · 4 oz, 8 oz</p></a><b>QAR 172</b><button class="add" data-add="cup">+ Add to request</button></div><div class="rs"><a href="/product.html" class="t"><img alt="Kraft lunch box" src="/assets/img/doop/YwEEE2h7Sj.webp"></a><a href="/product.html"><h4>Kraft lunch box</h4><p>Kraft · 500 ml to 2100 ml</p></a><b>QAR 196</b><button class="add" data-add="box">+ Add to request</button></div><div class="rs"><a href="/product.html" class="t"><img alt="Kraft deli box (KDB)" src="/assets/img/doop/_bXvhZgME-.webp"></a><a href="/product.html"><h4>Kraft deli box (KDB)</h4><p>Kraft · 650 ml to 1800 ml</p></a><b>QAR 96</b><button class="add" data-add="box">+ Add to request</button></div><p id="nr" hidden style="padding:18px 0;color:var(--muted)">No results. Try a different word, or <a href="/products.html" style="text-decoration:underline">browse all products</a>.</p></div></div></div>
<div style="display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--line);margin-top:6px;padding-top:16px;font-size:14px;font-weight:500"><a href="/products.html">Browse all products →</a><span class="mono" id="sc" role="status" aria-live="polite"></span></div></div></div>
</main>
<script>
(function(){
  var q=document.getElementById('q'),rows=[].slice.call(document.querySelectorAll('#rl .rs')),cnt=document.getElementById('cnt'),nr=document.getElementById('nr'),sc=document.getElementById('sc');
  if(!q||!rows.length)return;
  function run(){
    var t=q.value.trim().toLowerCase().split(/\s+/).filter(Boolean),n=0;
    rows.forEach(function(r){var txt=r.textContent.toLowerCase(),on=t.every(function(w){return txt.indexOf(w)>-1});r.style.display=on?'':'none';if(on)n++});
    nr.hidden=n>0;cnt.textContent='Products \u00b7 '+n+' result'+(n===1?'':'s');
    sc.textContent=t.length?(n+' result'+(n===1?'':'s')):'';
  }
  q.addEventListener('input',run);
  q.addEventListener('keydown',function(e){if(e.key==='Escape'&&q.value){e.preventDefault();q.value='';run()}});
  try{var m=/[?&]q=([^&]*)/.exec(location.search);if(m){q.value=decodeURIComponent(m[1].replace(/\+/g,' '));}}catch(_){}
  run();
})();
</script>
