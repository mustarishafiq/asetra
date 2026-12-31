# Asetra

Know who has every laptop, licence and box of pens in the office. Staff ask for what they need, the right people approve it, and every handover is recorded.

![A request is approved, a laptop is handed to a colleague, then the report shows what the office spent](docs/images/demo.gif)

[Watch the video in full quality](docs/images/demo.mp4) (28 seconds, no sound) · [Baca dalam Bahasa Melayu](README.ms.md)

## See it work

<table>
<tr>
<td width="300"><img src="docs/images/demo-phone.gif" alt="Animation: the same steps on a phone, where forms open as a panel from the bottom" width="280"></td>
<td>

**Hand over a laptop in a few taps.** Find it, search for the person, choose how long, and send it for approval.

- **Devices:** add one or many, automatic tags, QR labels, hand over, return, extend, repair, retire, current value, import and export
- **Licences:** encrypted keys, a record of every time a key is opened, seats, expiry dates and renewals
- **Stationery:** each branch keeps its own stock. Take, receive, recount, move between branches, and a buying list
- **Approvals:** on or off for devices, licences, stationery and stock transfers, with up to 4 steps or only above an RM amount
- **People:** what each person holds, and what they held before
- **Suppliers:** who supplies what, whom to call, and what was paid to each
- **Reports:** spending, device value and depreciation, empty licence seats, stationery use and repair costs. Filter by period and location, then print or export
- **Audit:** scan QR labels with the camera or type a tag, and see what has not been found
- **CSV exports** for everything above. Licence keys are never included
- **Platform owner** (`/owner`): customers, plans, prices and invoices
- English and Bahasa Melayu, light and dark, from 320px phones to desktops

</td>
</tr>
</table>

One installation can serve many companies, each with its own data and its own monthly or yearly plan.

### On a phone

| Home | Approvals | One device |
| --- | --- | --- |
| ![Home: what needs attention, with the most urgent on top](docs/images/home-phone.webp) | ![Requests with their approval steps](docs/images/approvals-phone.webp) | ![A device: its holder, value and warranty](docs/images/item-phone.webp) |

| Stationery | Reports | Bahasa Melayu |
| --- | --- | --- |
| ![Stationery with quantities to take](docs/images/stationery-phone.webp) | ![Spending report](docs/images/reports-phone.webp) | ![Home in Malay](docs/images/home-ms-phone.webp) |

### On a computer

| | |
| --- | --- |
| ![Home](docs/images/home.webp) **Home** | ![Approvals](docs/images/approvals.webp) **Approvals** |
| ![Approval steps in settings](docs/images/rules.webp) **Approval steps** | ![Licences with a renewal calendar](docs/images/licences.webp) **Licences** |
| ![Stationery at one branch](docs/images/stationery.webp) **Stationery** | ![Spending by month and by supplier](docs/images/reports.webp) **Reports** |
| ![A supplier with what was paid](docs/images/supplier.webp) **Supplier** | ![What one person holds](docs/images/person.webp) **Person** |
| ![Repairs in three columns](docs/images/repairs.webp) **Repairs** | ![Reports in Malay in dark mode](docs/images/reports-dark-ms.webp) **Dark, in Malay** |

The people, companies and figures in these pictures are sample data.

## Try it on your computer

You need PHP 8.3 with `pdo_sqlite` or `pdo_mysql`, `mbstring`, `xml` and `zip`, and Composer. There is no Node and no build step.

```bash
composer install
cp .env.example .env         # then set APP_ENV=local in .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed   # leave out --seed to start empty
php artisan serve
```

Open http://localhost:8000.

### Sample logins

Every password is `password`.

| Email | Role |
|---|---|
| admin@example.com | IT admin and platform owner |
| hod@example.com | Head of department |
| finance9@example.com | Finance |
| gm10@example.com | General manager |
| branch11@example.com | Branch manager |
| staff13@example.com | Staff |

Sample data cannot be added when `APP_ENV=production`, because everyone knows its password.

## Put it on a server

1. Point the site to the `public` folder, not the project folder.
2. Fill in `.env`: `APP_URL` (the real https address), `SESSION_SECURE_COOKIE=true`, the database, the `MAIL_` settings, `ASETRA_SELLER` and `ASETRA_PAY_TO`.
3. Run:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate      # once only
   php artisan migrate --force
   php artisan optimize
   ```
4. Name the platform owner. The account is created if it does not exist, and a link to set its password is shown:
   ```bash
   php artisan asetra:owner name@company.com
   ```
5. Add one cron job for daily reminders and invoices:
   ```
   * * * * * cd /path/to/asetra && php artisan schedule:run >> /dev/null 2>&1
   ```

Keep `APP_KEY` somewhere safe. Licence keys are encrypted with it and cannot be read again if it is lost.

To update, pull the new code, then run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force` and `php artisan optimize`. Back up the database first.

## Subscriptions

Change the price and limits of each plan at `/owner/plans`. The prices that come with it are examples. New customers get a trial, then an invoice. An invoice is marked as paid by itself when it is paid online, or the owner presses **Mark paid** after a bank transfer. After the grace period the account becomes read-only. Nothing is deleted, and everything can still be exported.

### Online payment

Connect one at `/owner/invoices`. One gateway is active at a time, and the money goes straight to the owner's own gateway account.

| Gateway | Keys it needs | Note |
| --- | --- | --- |
| Bayarcash | Portal Key, Personal Access Token, API Secret Key | Payment methods come from the portal and can be switched on or off after connecting |
| senangPay | Client ID, API key, Secret key | New accounts on DOKU. Copy the webhook address shown into Settings, Webhook |
| senangPay (old) | Merchant ID, Secret key | Copy the Return URL and Callback URL shown after connecting into the senangPay profile |
| SecurePay | UID, Auth token, Checksum token | The payer is asked for a phone number once |
| Billplz | Collection ID, Secret key, X Signature key | Needs a public https address |
| CHIP | Brand ID, Secret key | The key itself decides test or live |

- `APP_URL` must be the real https address, because gateways send the result there.
- An invoice counts as paid only when the gateway's signature is valid, or the gateway confirms it when asked directly. The `schedule:run` cron job checks again every 5 minutes.
- A wrong amount or a second payment is not thrown away. It appears on the Invoices page to be checked.
- Test accounts and the sample bank are not offered to customers when `APP_ENV=production`.
- There is no automatic deduction. Customers press **Pay** each period.

## Tests

```bash
php artisan test
```

They cover approval steps, reserved stock, separation between companies, roles, plan limits, invoices, import, report totals, exports, and every screen in Malay.

## Other people's work

The Plus Jakarta Sans font (OFL, `public/font/LICENSE`) and the zxing-wasm QR scanner (`public/js/zxing/LICENSE`).
