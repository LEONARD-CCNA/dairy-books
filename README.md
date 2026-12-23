# Dairy Books

Accounting for a dairy that buys milk from many small farmers in several countries. It records each delivery, pays hundreds of farmers in one run, keeps stock by batch so the oldest milk goes out first, warns before anything spoils, and turns all of it into proper double-entry books. PHP and SQLite, with a web interface and a JSON API.

It grew out of a requirements and design document from a KCA University information systems assignment. The dairy, farmers and figures in the demo are made up.

SCREENSHOT

## Try it

You need PHP 8.2 or later with SQLite, and [Composer](https://getcomposer.org).

```bash
composer install
php bin/dairy demo
composer serve
```

Open http://localhost:8080 and sign in as `accountant@example.com`, `manager@example.com`, `clerk@example.com`, `viewer@example.com` or `admin@example.com`. The demo password is `demo-password`.

For real books, skip the demo and add the first user with `php bin/dairy user "Your Name" you@example.com admin`.

## What it does

| Part | How it works |
| --- | --- |
| **Milk** | A delivery goes into raw milk stock and the farmer is owed for it at that day's price for the grade. Deliveries can be typed in, pasted as CSV, or sent by another system through the API. |
| **Farmer payments** | One run gathers every unpaid delivery in a period, takes off advances (never more than half of what a farmer earned) and makes the file a bank or mobile-money bulk payment page needs. Whoever prepares a run cannot approve it. |
| **Currencies** | KES, UGX, TZS, RWF, BIF and USD, each with its own decimals and dated exchange rates. When a debt is settled at a different rate from the day it was booked, the difference is posted as an exchange gain or loss. |
| **Stock** | Every batch has its own cost and expiry date. Sales and production take the oldest batch that is still in date. Expired batches can't be sold, and are written off to the books in one click. |
| **Sales** | Invoices with VAT at the selling country's rate, part payments, and a list of who owes what by days overdue. |
| **Assets** | Straight-line or reducing-balance depreciation, charged once a month. |
| **Reports** | Trial balance, income statement, balance sheet and VAT, worked out from the journal each time they are opened. |

```text
$ php bin/dairy trial-balance 2026-12-20
1000  Bank                               2,757,740.31                   
1100  Trade receivables                  2,297,588.38                   
1200  Raw milk stock                        60,415.13                   
1210  Finished goods stock                  31,525.14                   
1500  Plant and vehicles                 5,000,000.00                   
1590  Accumulated depreciation                                 80,166.67
2000  Owed to farmers                                         907,230.45
2100  VAT payable                                             299,498.79
3000  Capital                                               7,000,000.00
4000  Sales                                                 3,811,542.83
4900  Exchange gains and losses             12,164.85                   
5000  Cost of goods sold                 1,602,338.26                   
6000  Salaries and wages                   210,000.00                   
6010  Transport and fuel                    46,500.00                   
6100  Depreciation                          80,166.67                   
      Total (KES)                       12,098,438.74      12,098,438.74
```

## Decisions worth knowing

- **Money is never a float.** Amounts are whole numbers of the smallest unit. When a batch of stock is used in pieces, the last piece takes whatever cost is left, so no cent goes missing.
- **Posted entries can't be changed.** Database triggers refuse any update or delete on the journal and the audit log. A mistake is corrected with a reversing entry.
- **A sale is saved whole or not at all.** The invoice, stock movement and journal entry share one transaction.
- **The books must agree with what they stand for.** After every test, a check compares the ledger with the stock, invoices, advances and unpaid deliveries behind it.
- **Security:** password hashing, a lock after five wrong passwords, a token on every form, a strict content security policy, roles, and API tokens stored only as hashes.

## API

```bash
TOKEN=$(php bin/dairy token clerk@example.com)
curl -X POST localhost:8080/api/deliveries -H "Authorization: Bearer $TOKEN" \
  -d '{"ref":"SCALE-1042","farmer":"F001","date":"2026-12-20","litres":"36.5","grade":"A"}'
```

`ref` makes a repeat safe: sending the same delivery twice is refused with 409. The other addresses are `POST /api/invoices`, `GET /api/stock`, `GET /api/alerts` and `GET /api/reports/{trial-balance,income-statement,balance-sheet}`.

`php bin/dairy alerts` exits with code 2 when stock is about to expire, so a scheduled job can send a message. `php bin/dairy backup <file>` copies the books while they are in use.

## Tests

```bash
composer test                      # 48 tests over the rules, pages and API
cd e2e && npm ci && npm test       # the main jobs, in a real Chrome
```

## Not covered

Payroll, open foreign balances revalued at month end, and filing VAT returns. The VAT rates in the demo are each country's standard rate; an accountant should set which products are taxable. The built-in PHP server is for trying it out: put a real web server with HTTPS in front for daily use.
