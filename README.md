# Shop panel

One sign-in for **Xomexo** and **Pagal Hai Kya**.

- **Today**: both shops side by side: open or closed, orders and sales today, people on the site, a chart of the last 14 days, and everything waiting for somebody. Below: every order that needs action, oldest first.
- **Orders** from both shops in one list (India time), by group, shop, search and dates. **Each order opens in the panel**: what was bought, who it goes to, what happened, and a **Next step** box (confirm, ship with courier and tracking, deliver, cancel, mark returned, refuse a return, move back a step) plus a private note.
- **Asked**: questions, returns and cancellations waiting in both shops.
- **Stock**: every product (and every colour and size in Pagal Hai Kya) with sales in the last 30 days; type new counts and save.
- **Customers**: one line per customer in each shop, with orders and money spent.
- **Reports**: the same dates for both shops: sales, orders, average order, pieces, a bar per day, best sellers, where orders came from.
- **Live**: who is on each site now. **Team** and **Activity** for owners.

The panel keeps no copy of any shop's data and none of their rules. A move, a note or a stock count is sent to the shop, which does it with the same function its own admin uses (`order_move` in Pagal Hai Kya, `order_save` in Xomexo, `stock_move`), so its emails, stock rules and activity log stay the same. Refunds, gift payments, starting a return, address changes, products, coupons and settings open in the shop's own admin, already signed in.

## How it is joined to the shops

Each shop has three small files: `app/hub.php`, `api/hub.php` and `admin/hub-login.php`. In Pagal Hai Kya they are under `site/`.

- The shop and the panel share a key: `hub.key`. In Xomexo it sits next to the database. In Pagal Hai Kya it is in `phk-data`. It is never in git. If the file is missing, both endpoints answer 404 and the link is off.
- **Reads** are `GET /api/hub.php?do=summary|orders|order|stock|report|customers|inbox|live&as=<email>&t=<time>`, signed in the `X-Hub-Sign` header. **Changes** are `POST ?do=move|note|stock&as=&t=&n=<once>` with a JSON body; the signature covers the body, and each one works once. Anything older than 5 minutes is refused.
  - The shop answers as its own admin login with that email, so the shop's own Team ticks apply. A sub-admin without Stock gets no stock, and nobody without Reports or Money sees sales.
  - Switched-off logins, sellers and unknown emails get nothing.
- **Sign-in links** (`/admin/hub-login.php`) are signed separately, so a data signature can never be used as a sign-in. Each link works once, for 2 minutes, and only for a page under `/admin/`.

Each panel login has a list of shops and the email to use in each one. That email must be an active admin login in that shop.

## Putting it on the server

1. Update both shops. Their own deploy commands bring in the three files.
2. Clone this repo into the account that will run the panel, and point a subdomain's document root at `public/`. The root `.htaccess` answers 404 to anything that reaches the repo folder another way. On the shared server, `bin/install.sh` does steps 1 to 4 for panel.pagalhaikya.com.
3. As root: `bash <panel folder>/bin/setup.sh <account> <panel folder>`. This makes the two keys, puts a copy in each shop's data folder, and writes `app/config.php`.
4. `setup.sh` also makes the first owner login: your panel email is the Pagal Hai Kya owner email, and it opens each shop as that shop's owner. It prints the password, then runs `bin/check.php` to test both shops. Add other people under Team.

If a shop shows "Could not reach", the server may not be able to connect to its own domains. Put the server's IP in that shop's `'ip'` in `app/config.php`.

## Testing

Run the two shops and the panel locally:
- Xomexo: `php -S 127.0.0.1:8140 bin/dev-router.php`
- Pagal Hai Kya: `PHK_DATA=... php -S 127.0.0.1:8180 -t site`
- Panel: `PANEL_CONFIG=... php -S 127.0.0.1:8150 -t public`

Put a `hub.key` in each shop's data folder and the same keys in the panel config. Then run:

```
PANEL_CONFIG=... php test/run.php http://127.0.0.1:8150 <owner email> <password>
```

The script runs 95 checks:
- keys, signatures, old requests, links used twice, changed links;
- suspended logins and sub-admin limits;
- the panel's own sign-in, CSRF, the owner-only pages, and logins limited to one shop.

The test data it expects (old@, sunita@ and raj@example.com in Xomexo; boss@example.com in Pagal Hai Kya) is described at the top of each check.
