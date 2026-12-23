<?php
declare(strict_types=1);

namespace DairyBooks;

final class Auth
{
    /** What each role may do. Paying farmers takes two people: 'pay.prepare' and 'pay.approve' are kept apart. */
    public const CAN = [
        'viewer' => ['read'],
        'clerk' => ['read', 'milk', 'stock', 'sell'],
        'accountant' => ['read', 'milk', 'stock', 'sell', 'pay.prepare', 'receipts', 'journal', 'assets', 'rates'],
        'manager' => ['read', 'milk', 'stock', 'sell', 'receipts', 'pay.approve', 'rates', 'audit'],
        'admin' => ['read', 'milk', 'stock', 'sell', 'pay.prepare', 'pay.approve', 'receipts', 'journal', 'assets', 'rates', 'audit', 'users'],
    ];

    private const MAX_FAILURES = 5;
    private const LOCK_SECONDS = 900;

    public function __construct(private readonly Database $db)
    {
    }

    public function addUser(string $name, string $email, string $password, string $role): int
    {
        if (!isset(self::CAN[$role])) {
            throw new Problem('Role must be one of: ' . implode(', ', array_keys(self::CAN)) . '.');
        }
        if (strlen($password) < 10) {
            throw new Problem('A password needs at least 10 characters.');
        }
        return $this->db->insert('users', [
            'name' => $name, 'email' => strtolower(trim($email)), 'role' => $role, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    /** @return array<string,mixed> the user */
    public function login(string $email, string $password): array
    {
        $email = strtolower(trim($email));
        $failures = (int) $this->db->value('SELECT COUNT(*) FROM login_failures WHERE email = ? AND at > ?', [$email, time() - self::LOCK_SECONDS]);
        if ($failures >= self::MAX_FAILURES) {
            throw new Problem('Too many wrong passwords. Try again in 15 minutes.', 429);
        }
        $user = $this->db->one('SELECT * FROM users WHERE email = ?', [$email]);
        if (!$user) {
            password_hash($password, PASSWORD_DEFAULT); // takes as long as a real check, so timing does not show which addresses exist
        }
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->db->insert('login_failures', ['email' => $email, 'at' => time()]);
            throw new Problem('Wrong email or password.', 401);
        }
        $this->db->run('DELETE FROM login_failures WHERE email = ?', [$email]);
        return $user;
    }

    /** Makes a new API token for a user. Only its hash is kept, so it is shown once. */
    public function issueToken(int $userId): string
    {
        $token = 'db_' . bin2hex(random_bytes(24));
        $this->db->run('UPDATE users SET token_hash = ? WHERE id = ?', [hash('sha256', $token), $userId]);
        return $token;
    }

    /** @return array<string,mixed> */
    public function byToken(string $token): array
    {
        return $this->db->one('SELECT * FROM users WHERE token_hash = ?', [hash('sha256', $token)]) ?? throw new Problem('That API token is not valid.', 401);
    }

    /** @param array<string,mixed> $user */
    public static function allows(array $user, string $what): bool
    {
        return in_array($what, self::CAN[$user['role']] ?? [], true);
    }

    /** @param array<string,mixed> $user */
    public static function need(array $user, string $what): void
    {
        if (!self::allows($user, $what)) {
            throw new Problem("Your role ({$user['role']}) is not allowed to do that.", 403);
        }
    }
}
