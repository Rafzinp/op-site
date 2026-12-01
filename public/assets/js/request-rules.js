/* Rules shared by the request drawer and the quote form. Kept apart so they can be tested on their own. */
(function (root) {
  var MAX = 10000;   // cartons per line, the same limit the server applies
  var rules = {
    MAX: MAX,
    clamp: function (q) { return Math.max(1, Math.min(MAX, Math.floor(q))); },
    // A retry of identical content keeps its key (stored once). Edited content gets a new key, so the edit is not lost.
    keyFor: function (meta, signature, uuid) {
      if (meta.sig && meta.sig !== signature) meta.key = '';
      if (!meta.key) meta.key = uuid();
      meta.sig = signature;
      return meta.key;
    },
    // Posts with the security token; if the session has expired, gets a new token and sends once more.
    send: function (fetcher, base, path, options, token, keep) {
      var attempt = function (current) {
        options.headers['X-CSRF-Token'] = current;
        return fetcher(base + path, Object.assign({}, options, { headers: Object.assign({}, options.headers) }));
      };
      var renew = function () {
        return fetcher(base + 'api/token').then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('token')); })
          .then(function (d) { keep(d.token); return attempt(d.token); });
      };
      if (!token) return renew();
      return attempt(token).then(function (first) { return first.status === 419 ? renew() : first; });
    }
  };
  if (typeof module === 'object' && module.exports) module.exports = rules;
  else root.opRules = rules;
})(this);
