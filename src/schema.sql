CREATE TABLE users (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL, role TEXT NOT NULL CHECK (role IN ('admin','manager','accountant','clerk','viewer')),
  token_hash TEXT UNIQUE
);
CREATE TABLE login_failures (email TEXT NOT NULL, at INTEGER NOT NULL);

CREATE TABLE accounts (
  code TEXT PRIMARY KEY, name TEXT NOT NULL,
  type TEXT NOT NULL CHECK (type IN ('asset','liability','equity','income','expense'))
);
CREATE TABLE journal (
  id INTEGER PRIMARY KEY, date TEXT NOT NULL, memo TEXT NOT NULL, source TEXT NOT NULL,
  ref TEXT UNIQUE, user_id INTEGER REFERENCES users(id), reverses INTEGER UNIQUE REFERENCES journal(id),
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE journal_lines (
  id INTEGER PRIMARY KEY, journal_id INTEGER NOT NULL REFERENCES journal(id),
  account TEXT NOT NULL REFERENCES accounts(code),
  base INTEGER NOT NULL CHECK (base <> 0),  -- KES cents, debit positive, credit negative
  currency TEXT NOT NULL, amount INTEGER NOT NULL
);
CREATE INDEX lines_by_account ON journal_lines(account);
CREATE INDEX journal_by_date ON journal(date);

-- Posted entries are never edited. A mistake is corrected with a reversing entry.
CREATE TRIGGER journal_no_update BEFORE UPDATE ON journal BEGIN SELECT RAISE(ABORT, 'journal entries cannot be changed'); END;
CREATE TRIGGER journal_no_delete BEFORE DELETE ON journal BEGIN SELECT RAISE(ABORT, 'journal entries cannot be deleted'); END;
CREATE TRIGGER lines_no_update BEFORE UPDATE ON journal_lines BEGIN SELECT RAISE(ABORT, 'journal lines cannot be changed'); END;
CREATE TRIGGER lines_no_delete BEFORE DELETE ON journal_lines BEGIN SELECT RAISE(ABORT, 'journal lines cannot be deleted'); END;

CREATE TABLE exchange_rates (
  currency TEXT NOT NULL, date TEXT NOT NULL, rate INTEGER NOT NULL CHECK (rate > 0), -- KES per unit, x 1,000,000
  PRIMARY KEY (currency, date)
);
CREATE TABLE locations (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, country TEXT NOT NULL, currency TEXT NOT NULL,
  kind TEXT NOT NULL CHECK (kind IN ('plant','collection','depot'))
);

CREATE TABLE farmers (
  id INTEGER PRIMARY KEY, code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, phone TEXT NOT NULL,
  location_id INTEGER NOT NULL REFERENCES locations(id)
);
CREATE TABLE milk_prices (
  currency TEXT NOT NULL, grade TEXT NOT NULL CHECK (grade IN ('A','B','C')), from_date TEXT NOT NULL,
  price INTEGER NOT NULL CHECK (price > 0), PRIMARY KEY (currency, grade, from_date)
);
CREATE TABLE payment_batches (
  id INTEGER PRIMARY KEY, currency TEXT NOT NULL, from_date TEXT NOT NULL, to_date TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','approved','paid','cancelled')),
  created_by INTEGER REFERENCES users(id), approved_by INTEGER REFERENCES users(id), paid_on TEXT
);
CREATE TABLE deliveries (
  id INTEGER PRIMARY KEY, farmer_id INTEGER NOT NULL REFERENCES farmers(id), date TEXT NOT NULL,
  litres INTEGER NOT NULL CHECK (litres > 0), grade TEXT NOT NULL, currency TEXT NOT NULL,
  amount INTEGER NOT NULL, base INTEGER NOT NULL, ref TEXT UNIQUE,
  payment_batch_id INTEGER REFERENCES payment_batches(id)
);
CREATE INDEX unpaid_deliveries ON deliveries(currency, date) WHERE payment_batch_id IS NULL;
CREATE TABLE advances (
  id INTEGER PRIMARY KEY, farmer_id INTEGER NOT NULL REFERENCES farmers(id), date TEXT NOT NULL,
  currency TEXT NOT NULL, amount INTEGER NOT NULL, remaining INTEGER NOT NULL, remaining_base INTEGER NOT NULL
);
CREATE TABLE payment_lines (
  batch_id INTEGER NOT NULL REFERENCES payment_batches(id), farmer_id INTEGER NOT NULL REFERENCES farmers(id),
  litres INTEGER NOT NULL, gross INTEGER NOT NULL, gross_base INTEGER NOT NULL,
  deduction INTEGER NOT NULL, net INTEGER NOT NULL, PRIMARY KEY (batch_id, farmer_id)
);

CREATE TABLE products (
  id INTEGER PRIMARY KEY, sku TEXT NOT NULL UNIQUE, name TEXT NOT NULL, unit TEXT NOT NULL,
  shelf_days INTEGER NOT NULL, taxable INTEGER NOT NULL DEFAULT 1, raw INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE stock_batches (
  id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL REFERENCES products(id),
  location_id INTEGER NOT NULL REFERENCES locations(id), received_on TEXT NOT NULL, expires_on TEXT NOT NULL,
  qty INTEGER NOT NULL CHECK (qty > 0), remaining INTEGER NOT NULL CHECK (remaining >= 0),
  remaining_cost INTEGER NOT NULL CHECK (remaining_cost >= 0)
);
CREATE INDEX open_batches ON stock_batches(product_id, location_id, received_on) WHERE remaining > 0;
CREATE TABLE stock_moves (
  id INTEGER PRIMARY KEY, batch_id INTEGER NOT NULL REFERENCES stock_batches(id), date TEXT NOT NULL,
  kind TEXT NOT NULL, qty INTEGER NOT NULL, cost INTEGER NOT NULL
);

CREATE TABLE tax_rates (country TEXT PRIMARY KEY, rate INTEGER NOT NULL); -- basis points
CREATE TABLE customers (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, currency TEXT NOT NULL, terms_days INTEGER NOT NULL DEFAULT 30
);
CREATE TABLE invoices (
  id INTEGER PRIMARY KEY, number TEXT NOT NULL UNIQUE, customer_id INTEGER NOT NULL REFERENCES customers(id),
  location_id INTEGER NOT NULL REFERENCES locations(id), date TEXT NOT NULL, due_on TEXT NOT NULL,
  currency TEXT NOT NULL, net INTEGER NOT NULL, tax INTEGER NOT NULL, tax_base INTEGER NOT NULL,
  outstanding INTEGER NOT NULL CHECK (outstanding >= 0), outstanding_base INTEGER NOT NULL
);
CREATE TABLE invoice_lines (
  id INTEGER PRIMARY KEY, invoice_id INTEGER NOT NULL REFERENCES invoices(id),
  product_id INTEGER NOT NULL REFERENCES products(id), qty INTEGER NOT NULL, price INTEGER NOT NULL,
  net INTEGER NOT NULL, cost INTEGER NOT NULL
);

CREATE TABLE assets (
  id INTEGER PRIMARY KEY, name TEXT NOT NULL, bought_on TEXT NOT NULL, cost INTEGER NOT NULL CHECK (cost > 0),
  residual INTEGER NOT NULL DEFAULT 0, method TEXT NOT NULL CHECK (method IN ('straight','reducing')),
  life_months INTEGER, yearly_rate INTEGER, depreciated INTEGER NOT NULL DEFAULT 0
);
CREATE TABLE depreciation (
  asset_id INTEGER NOT NULL REFERENCES assets(id), month TEXT NOT NULL, amount INTEGER NOT NULL,
  PRIMARY KEY (asset_id, month)
);

CREATE TABLE audit_log (
  id INTEGER PRIMARY KEY, at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, user_id INTEGER, action TEXT NOT NULL, detail TEXT NOT NULL
);
CREATE TRIGGER audit_no_update BEFORE UPDATE ON audit_log BEGIN SELECT RAISE(ABORT, 'the audit log cannot be changed'); END;
CREATE TRIGGER audit_no_delete BEFORE DELETE ON audit_log BEGIN SELECT RAISE(ABORT, 'the audit log cannot be deleted'); END;
