/* Rules shared by the request drawer and the quote form. Kept apart so they can be tested on their own. */
(function (root) {
  var MAX = 10000;   // cartons per line, the same limit the server applies
  // the old static site's built-in products, whose names were not saved in the visitor's list
  var OLD = { cup: 'Paper cup 8 oz', box: 'Kraft takeaway box', deli: 'Kraft deli box (KDB)', bag: 'Kraft paper bag, medium', bagasse: 'Bagasse container 750 ml' };
  var nameFor = function (id, saved, defs) {
    return saved || (defs && Object.prototype.hasOwnProperty.call(defs, id) && defs[id].name) || (Object.prototype.hasOwnProperty.call(OLD, id) ? OLD[id] : id.replace(/-/g, ' '));
  };
  var rules = {
    // Before the drawer is drawn: the saved list (once), the products asked for, and whatever has been liked by now.
    // A wishlist that cannot be fetched must not keep the visitor from their request list.
    prepare: function (sync, load, ids, wished) {
      return sync().then(function () { return load(ids); })
        .then(function () { return load(wished()).catch(function () {}); });
    },
    nameFor: nameFor,
    // readable names of the wanted products that are not available
    missing: function (ids, has) { return ids.filter(function (id) { return !has(id); }).map(function (id) { return nameFor(id, '', null); }); },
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
