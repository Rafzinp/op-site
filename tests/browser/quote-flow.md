# Quote flow browser checks (phone width, 375px)

Run the local server, import the catalogue, and keep one product hidden.

| # | Steps | Expected |
|---|---|---|
| a | Add a product, open the drawer, fill name and phone, send. Repeat from `/request-for-quote.html` with email | Each appears once in `quote_requests`; the reference shown matches |
| b | Fill name, phone, email and a note. Make `/api/quote` fail (offline or forced 500), send, then restore and send again | After the failure: items, name, phone, email and note are all still there and an error shows. Retry succeeds with the same `submission_key` |
| c | Set `localStorage['oslopack-request']` to `cup`, a hidden product and a published one; reload; open the drawer; send | `cup` and the hidden product are named and removed; the third sends |
| d | Press Send twice quickly | One request stored |
| e | Attach an artwork file over 20 MB on the quote page | Size message; typed values stay |

No console errors apart from the failures forced in b.
