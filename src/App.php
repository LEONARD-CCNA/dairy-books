<?php
declare(strict_types=1);

namespace DairyBooks;

/** The web pages and the JSON API. It is given the request and returns the response, so tests can drive it directly. */
final class App
{
    public bool $newSession = false;

    private const PAGES = [
        '/' => ['Overview', 'read'], '/milk' => ['Milk', 'read'], '/payments' => ['Farmer payments', 'read'],
        '/stock' => ['Stock', 'read'], '/sales' => ['Sales', 'read'], '/reports' => ['Reports', 'read'],
        '/journal' => ['Journal', 'read'], '/assets' => ['Assets', 'read'], '/audit' => ['Audit log', 'audit'],
    ];

    /** @param array<string,mixed> $session */
    public function __construct(private readonly Books $books, private array &$session, private readonly ?string $today = null)
    {
    }

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $form
     * @return array{0:int,1:array<string,string>,2:string}
     */
    public function handle(string $method, string $path, array $query = [], array $form = [], string $authorization = '', string $body = ''): array
    {
        if (str_starts_with($path, '/api/')) {
            return $this->api($method, $path, $query, $authorization, $body);
        }
        $user = isset($this->session['user']) ? $this->books->db->one('SELECT * FROM users WHERE id = ?', [$this->session['user']]) : null;
        $this->session['csrf'] ??= bin2hex(random_bytes(16));

        if ($method === 'POST') {
            if (!is_string($form['csrf'] ?? null) || !hash_equals($this->session['csrf'], $form['csrf'])) {
                return $this->page('login', 400, ['error' => 'This page had expired. Please try again.']);
            }
            if ($path === '/login') {
                return $this->login($form);
            }
            if (!$user) {
                return self::redirect('/login');
            }
            if ($path === '/logout') {
                $this->session = [];
                $this->newSession = true;
                return self::redirect('/login');
            }
            try {
                [$to, $message] = $this->act($path, array_map(fn ($v) => is_string($v) ? trim($v) : $v, $form), $user);
                $this->session['flash'] = ['ok', $message];
            } catch (Problem $e) {
                $to = $form['back'] ?? '/' . explode('/', $path)[1];
                $this->session['flash'] = ['error', $e->getMessage()];
            }
            return self::redirect(is_string($to) && preg_match('~^/(?!/)[\w/?=&-]*$~', $to) ? $to : '/');
        }
        if ($path === '/login') {
            return $this->page('login');
        }
        if (!$user) {
            return self::redirect('/login');
        }
        try {
            if (preg_match('~^/payments/(\d+)(/file)?$~', $path, $m)) {
                Auth::need($user, 'read');
                $id = (int) $m[1];
                if (isset($m[2])) {
                    Auth::need($user, 'pay.prepare');
                    return [200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => "attachment; filename=\"farmer-payments-$id.csv\""], $this->books->farmers->paymentFile($id)];
                }
                return $this->page('payment', 200, ['id' => $id], $user, "Payment run $id");
            }
            if (!isset(self::PAGES[$path])) {
                throw new Problem('There is no page at this address.', 404);
            }
            [$title, $permission] = self::PAGES[$path];
            Auth::need($user, $permission);
            return $this->page($path === '/' ? 'overview' : substr($path, 1), 200, ['query' => $query], $user, $title);
        } catch (Problem $e) {
            return $this->page('problem', $e->status, ['error' => $e->getMessage()], $user, 'Something went wrong');
        }
    }

    /** @param array<string,mixed> $form @return array{0:int,1:array<string,string>,2:string} */
    private function login(array $form): array
    {
        try {
            $user = $this->books->auth->login((string) ($form['email'] ?? ''), (string) ($form['password'] ?? ''));
        } catch (Problem $e) {
            return $this->page('login', $e->status, ['error' => $e->getMessage(), 'email' => (string) ($form['email'] ?? '')]);
        }
        $this->session = ['user' => $user['id'], 'csrf' => bin2hex(random_bytes(16))];
        $this->newSession = true;
        $this->books->log($user['id'], 'login', $user['email']);
        return self::redirect('/');
    }

    /**
     * Carries out a posted form and returns where to go next and what to say.
     *
     * @param array<string,mixed> $f
     * @param array<string,mixed> $user
     * @return array{0:string,1:string}
     */
    private function act(string $path, array $f, array $user): array
    {
        $b = $this->books;
        $me = (int) $user['id'];
        $s = fn (string $k): string => is_string($f[$k] ?? null) ? $f[$k] : throw new Problem("$k is missing.");
        $i = fn (string $k): int => (int) $s($k);
        $may = fn (string $what) => Auth::need($user, $what);

        $result = match (true) {
            $path === '/milk/deliver' => [$may('milk'), $b->farmers->deliver($s('farmer'), $s('date'), $s('litres'), $s('grade'), $me), '/milk', 'Delivery recorded.'],
            $path === '/milk/farmer' => [$may('milk'), $b->farmers->add($s('code'), $s('name'), $s('phone'), $i('location')), '/milk', 'Farmer added.'],
            $path === '/milk/import' => [$may('milk'), $n = $b->farmers->importCsv($s('csv'), $me), '/milk', "$n deliveries imported."],
            $path === '/milk/advance' => [$may('pay.prepare'), $b->farmers->advance($i('farmer_id'), $s('date'), $s('amount'), $me), '/milk', 'Advance paid.'],
            $path === '/payments/prepare' => [$may('pay.prepare'), $id = $b->farmers->prepare($s('currency'), $s('from'), $s('to'), $me), "/payments/$id", "Run $id is ready for someone else to approve."],
            $path === '/payments/approve' => [$may('pay.approve'), $b->farmers->approve($i('id'), $me), '/payments/' . $i('id'), 'Approved. Download the payment file, pay it at the bank, then record it here.'],
            $path === '/payments/pay' => [$may('pay.prepare'), $b->farmers->pay($i('id'), $s('date'), $me), '/payments/' . $i('id'), 'Recorded as paid.'],
            $path === '/payments/cancel' => [$may('pay.prepare'), $b->farmers->cancel($i('id')), '/payments', 'Run cancelled. Its deliveries can be paid in another run.'],
            $path === '/stock/produce' => [$may('stock'), $b->stock->produce($i('product'), $i('location'), $s('date'), $s('output'), $s('litres'), $me), '/stock', 'Production recorded.'],
            $path === '/stock/transfer' => [$may('stock'), $b->stock->transfer($i('product'), $i('from'), $i('to'), $s('date'), $s('quantity')), '/stock', 'Stock moved.'],
            $path === '/stock/writeoff' => [$may('stock'), $loss = $b->stock->writeOffExpired($this->today(), $me), '/stock', $loss ? 'Written off KES ' . Money::format($loss) . '.' : 'Nothing has expired.'],
            $path === '/sales/invoice' => [$may('sell'), $b->sales->invoice($i('customer'), $i('location'), $s('date'), $this->lines($f), $me), '/sales', 'Invoice saved.'],
            $path === '/sales/receive' => [$may('receipts'), $b->sales->receive($i('invoice'), $s('date'), $s('amount'), $me), '/sales', 'Payment recorded.'],
            $path === '/journal/post' => [$may('journal'), $b->ledger->manual($s('date'), $s('memo') ?: 'Manual entry', $this->entry($f), $me), '/journal', 'Entry posted.'],
            $path === '/journal/reverse' => [$may('journal'), $b->ledger->reverse($i('id'), $this->today(), $me), '/journal', 'Entry reversed.'],
            $path === '/assets/buy' => [$may('assets'), $b->assets->buy($s('name'), $s('date'), $s('cost'), $s('residual'), $s('method'), $s('term'), $me), '/assets', 'Asset added.'],
            $path === '/assets/depreciate' => [$may('assets'), $d = $b->assets->depreciate($s('month'), $me), '/assets', $d ? 'Charged KES ' . Money::format($d) . '.' : 'That month was already charged.'],
            default => throw new Problem('There is no such action.', 404),
        };
        unset($f['csrf'], $f['back'], $f['csv']);
        $b->log($me, trim($path, '/'), (string) json_encode($f, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return [$result[2], $result[3]];
    }

    /** @param array<string,mixed> $f @return list<array{sku:string,qty:string,price:string}> */
    private function lines(array $f): array
    {
        $out = [];
        foreach ((array) ($f['sku'] ?? []) as $n => $sku) {
            if (trim((string) ($f['qty'][$n] ?? '')) !== '') {
                $out[] = ['sku' => (string) $sku, 'qty' => (string) $f['qty'][$n], 'price' => (string) ($f['price'][$n] ?? '')];
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $f @return list<array{0:string,1:int}> */
    private function entry(array $f): array
    {
        $out = [];
        foreach ((array) ($f['account'] ?? []) as $n => $account) {
            $debit = trim((string) ($f['debit'][$n] ?? '')) ?: '0';
            $credit = trim((string) ($f['credit'][$n] ?? '')) ?: '0';
            $out[] = [(string) $account, Money::parse($debit, Money::BASE) - Money::parse($credit, Money::BASE)];
        }
        return $out;
    }

    /**
     * The API other systems use, with "Authorization: Bearer <token>".
     *
     * @param array<string,mixed> $query
     * @return array{0:int,1:array<string,string>,2:string}
     */
    private function api(string $method, string $path, array $query, string $authorization, string $body): array
    {
        $b = $this->books;
        $date = is_string($query['date'] ?? null) ? $query['date'] : $this->today();
        $from = is_string($query['from'] ?? null) ? $query['from'] : substr($date, 0, 8) . '01';
        try {
            if (!preg_match('/^Bearer (\S+)$/', $authorization, $m)) {
                throw new Problem('Send an API token as "Authorization: Bearer <token>".', 401);
            }
            $user = $b->auth->byToken($m[1]);
            $in = $method === 'POST' ? json_decode($body, true) : [];
            if (!is_array($in)) {
                throw new Problem('The body must be a JSON object.', 400);
            }
            $s = fn (string $k): string => is_scalar($in[$k] ?? null) ? (string) $in[$k] : throw new Problem("$k is missing.");
            Dates::check($date);
            Dates::check($from);
            $status = 200;
            switch ("$method $path") {
                case 'POST /api/deliveries':
                    Auth::need($user, 'milk');
                    $id = $b->farmers->deliver($s('farmer'), $s('date'), $s('litres'), $s('grade'), $user['id'], $s('ref'));
                    $b->log($user['id'], 'api/deliveries', $s('ref'));
                    [$status, $data] = [201, ['id' => $id]];
                    break;
                case 'POST /api/invoices':
                    Auth::need($user, 'sell');
                    $lines = array_map(fn ($l) => ['sku' => (string) ($l['sku'] ?? ''), 'qty' => (string) ($l['qty'] ?? ''), 'price' => (string) ($l['price'] ?? '')], array_filter((array) ($in['lines'] ?? []), is_array(...)));
                    $id = $b->sales->invoice((int) $s('customer'), (int) $s('location'), $s('date'), array_values($lines), $user['id']);
                    $b->log($user['id'], 'api/invoices', (string) $id);
                    [$status, $data] = [201, $b->db->one('SELECT id, number, currency, net, tax, due_on FROM invoices WHERE id = ?', [$id])];
                    break;
                case 'GET /api/stock':
                    $data = $b->stock->onHand();
                    break;
                case 'GET /api/alerts':
                    $data = $b->stock->alerts($date);
                    break;
                case 'GET /api/reports/trial-balance':
                    $data = $b->reports->trialBalance($date);
                    break;
                case 'GET /api/reports/income-statement':
                    $data = $b->reports->incomeStatement($from, $date);
                    break;
                case 'GET /api/reports/balance-sheet':
                    $data = $b->reports->balanceSheet($date);
                    break;
                default:
                    throw new Problem('There is nothing at this address.', 404);
            }
        } catch (Problem $e) {
            [$status, $data] = [$e->status, ['error' => $e->getMessage()]];
        }
        return [$status, ['Content-Type' => 'application/json'], (string) json_encode($data, JSON_UNESCAPED_UNICODE)];
    }

    /** @param array<string,mixed> $vars @param array<string,mixed>|null $user @return array{0:int,1:array<string,string>,2:string} */
    private function page(string $view, int $status = 200, array $vars = [], ?array $user = null, string $title = 'Sign in'): array
    {
        $vars += [
            'b' => $this->books, 'user' => $user, 'title' => $title, 'today' => $this->today(), 'csrf' => $this->session['csrf'],
            'can' => fn (string $what) => $user !== null && Auth::allows($user, $what),
            'pages' => array_filter(self::PAGES, fn ($p) => $user !== null && Auth::allows($user, $p[1])),
            'flash' => $this->session['flash'] ?? null,
        ];
        unset($this->session['flash']);
        $render = static function (string $__view, array $__vars): string {
            extract($__vars, EXTR_SKIP);
            ob_start();
            require __DIR__ . "/../views/$__view.php";
            return (string) ob_get_clean();
        };
        require_once __DIR__ . '/../views/helpers.php';
        return [$status, ['Content-Type' => 'text/html; charset=utf-8'], $render('layout', [...$vars, 'content' => $render($view, $vars), 'view' => $view])];
    }

    private function today(): string
    {
        return $this->today ?? date('Y-m-d');
    }

    /** @return array{0:int,1:array<string,string>,2:string} */
    private static function redirect(string $to): array
    {
        return [303, ['Location' => $to], ''];
    }
}
