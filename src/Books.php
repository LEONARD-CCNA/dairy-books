<?php
declare(strict_types=1);

namespace DairyBooks;

/** Puts the modules together on one database. */
final class Books
{
    public readonly Money $money;
    public readonly Ledger $ledger;
    public readonly Stock $stock;
    public readonly Farmers $farmers;
    public readonly Sales $sales;
    public readonly Assets $assets;
    public readonly Reports $reports;
    public readonly Auth $auth;

    public function __construct(public readonly Database $db)
    {
        $this->money = new Money($db);
        $this->ledger = new Ledger($db);
        $this->stock = new Stock($db, $this->ledger);
        $this->farmers = new Farmers($db, $this->money, $this->ledger, $this->stock);
        $this->sales = new Sales($db, $this->money, $this->ledger, $this->stock);
        $this->assets = new Assets($db, $this->ledger);
        $this->reports = new Reports($db);
        $this->auth = new Auth($db);
    }

    public function log(?int $userId, string $action, string $detail): void
    {
        $this->db->insert('audit_log', ['user_id' => $userId, 'action' => $action, 'detail' => $detail]);
    }
}
