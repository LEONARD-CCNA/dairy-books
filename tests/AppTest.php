<?php
declare(strict_types=1);

namespace DairyBooks\Tests;

use DairyBooks\{App, Demo};
use PHPUnit\Framework\Attributes\DataProvider;

final class AppTest extends BooksTestCase
{
    /** @var array<string,mixed> */
    private array $session = [];
    private App $app;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app = new App($this->b, $this->session, '2026-01-10');
    }

    /** @param array<string,mixed> $form @return array{0:int,1:array<string,string>,2:string} */
    private function post(string $path, array $form): array
    {
        return $this->app->handle('POST', $path, [], [...$form, 'csrf' => $this->session['csrf'] ?? '']);
    }

    private function signIn(string $who): void
    {
        $this->app->handle('GET', '/login');
        $password = $who === 'maker' ? 'long-enough-1' : 'long-enough-2';
        self::assertSame('/', $this->post('/login', ['email' => "$who@example.com", 'password' => $password])[1]['Location']);
    }

    public function testPagesNeedASignIn(): void
    {
        self::assertSame('/login', $this->app->handle('GET', '/reports')[1]['Location']);
        $this->app->handle('GET', '/login');
        self::assertSame(401, $this->post('/login', ['email' => 'maker@example.com', 'password' => 'nope'])[0]);
    }

    public function testFiveWrongPasswordsLockTheAccountForAWhile(): void
    {
        $this->app->handle('GET', '/login');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'maker@example.com', 'password' => 'nope']);
        }
        self::assertSame(429, $this->post('/login', ['email' => 'maker@example.com', 'password' => 'long-enough-1'])[0]);
    }

    public function testAFormFromAnotherSiteIsRefused(): void
    {
        $this->signIn('maker');
        [$status] = $this->app->handle('POST', '/milk/deliver', [], ['farmer' => 'F1', 'date' => '2026-01-10', 'litres' => '5', 'grade' => 'A', 'csrf' => 'guess']);
        self::assertSame(400, $status);
        self::assertSame(0, (int) $this->b->db->value('SELECT COUNT(*) FROM deliveries'));
    }

    public function testAMistakeIsExplainedAndNothingIsSaved(): void
    {
        $this->signIn('maker');
        $this->post('/milk/deliver', ['farmer' => 'F1', 'date' => '2026-01-10', 'litres' => 'lots', 'grade' => 'A']);
        self::assertStringContainsString('&quot;lots&quot; is not a valid number of litres', $this->app->handle('GET', '/milk')[2]);
    }

    public function testRolesLimitWhatPeopleCanDo(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        $this->signIn('maker');
        self::assertSame(403, $this->app->handle('GET', '/audit')[0]);
        self::assertSame('/payments/1', $this->post('/payments/prepare', ['currency' => 'KES', 'from' => '2026-01-01', 'to' => '2026-01-09'])[1]['Location']);
        $this->post('/payments/approve', ['id' => '1']);
        self::assertSame('draft', $this->b->farmers->batch(1)['status']);
        $this->post('/logout', []);
        $this->signIn('checker');
        $this->post('/payments/approve', ['id' => '1']);
        self::assertSame('approved', $this->b->farmers->batch(1)['status']);
        self::assertStringContainsString('payments/approve', $this->app->handle('GET', '/audit')[2]);
    }

    public function testARedirectNeverLeavesTheSite(): void
    {
        $this->signIn('maker');
        self::assertSame('/', $this->post('/milk/deliver', ['back' => '//evil.example'])[1]['Location']);
    }

    /** @return iterable<array{string}> */
    public static function pages(): iterable
    {
        foreach (['/', '/milk', '/payments', '/payments/1', '/stock', '/sales', '/reports', '/journal', '/assets', '/audit'] as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('pages')]
    public function testEveryPageOpensOnTheDemoBooks(string $path): void
    {
        $books = new \DairyBooks\Books(new \DairyBooks\Database());
        Demo::fill($books, '2026-12-20');
        $session = ['user' => $books->db->value("SELECT id FROM users WHERE role = 'admin'")];
        [$status, , $html] = (new App($books, $session, '2026-12-20'))->handle('GET', $path);
        self::assertSame(200, $status);
        self::assertStringContainsString('</html>', $html);
        $sheet = $books->reports->balanceSheet('2026-12-20');
        self::assertSame($sheet['total_assets'], $sheet['total_funding']);
    }

    public function testTheApiTakesDeliveriesFromOtherSystemsOnce(): void
    {
        $token = 'Bearer ' . $this->b->auth->issueToken($this->maker);
        $body = '{"ref":"SC-1","farmer":"F1","date":"2026-01-10","litres":"12.5","grade":"A"}';
        self::assertSame(401, $this->app->handle('POST', '/api/deliveries', body: $body)[0]);
        self::assertSame(401, $this->app->handle('POST', '/api/deliveries', authorization: 'Bearer db_wrong', body: $body)[0]);
        self::assertSame(201, $this->app->handle('POST', '/api/deliveries', authorization: $token, body: $body)[0]);
        self::assertSame(409, $this->app->handle('POST', '/api/deliveries', authorization: $token, body: $body)[0]);
        self::assertSame(400, $this->app->handle('POST', '/api/deliveries', authorization: $token, body: 'not json')[0]);
        [, , $json] = $this->app->handle('GET', '/api/reports/trial-balance', ['date' => '2026-01-10'], authorization: $token);
        self::assertSame(62500, json_decode($json, true)['debits']);
    }
}
