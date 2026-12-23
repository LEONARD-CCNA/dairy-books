<?php
declare(strict_types=1);

namespace DairyBooks\Tests;

use DairyBooks\Ledger;

final class LedgerTest extends BooksTestCase
{
    public function testRefusesAnEntryThatDoesNotBalance(): void
    {
        $this->assertProblem('differ by KES 1.00', fn () => $this->b->ledger->post('2026-01-05', 'x', 'manual', [['1000', 500], ['3000', -400]]));
        $this->assertProblem('at least two lines', fn () => $this->b->ledger->post('2026-01-05', 'x', 'manual', []));
        $this->assertProblem('no account 9999', fn () => $this->b->ledger->post('2026-01-05', 'x', 'manual', [['9999', 500], ['3000', -500]]));
        self::assertSame(0, (int) $this->b->db->value('SELECT COUNT(*) FROM journal'));
    }

    public function testAReferenceIsPostedOnlyOnce(): void
    {
        $post = fn () => $this->b->ledger->post('2026-01-05', 'x', 'manual', [['1000', 500], ['3000', -500]], ref: 'A1');
        $post();
        $this->assertProblem('already in the books', $post);
    }

    public function testEntriesCannotBeEditedOrDeletedEvenInTheDatabase(): void
    {
        $this->b->ledger->post('2026-01-05', 'x', 'manual', [['1000', 500], ['3000', -500]]);
        foreach (['UPDATE journal_lines SET base = 1', 'DELETE FROM journal_lines', "UPDATE journal SET memo = ''", 'DELETE FROM journal'] as $sql) {
            try {
                $this->b->db->run($sql);
                self::fail("$sql went through");
            } catch (\PDOException $e) {
                self::assertStringContainsString('cannot be', $e->getMessage());
            }
        }
    }

    public function testReversingCancelsAnEntryOnce(): void
    {
        $id = $this->b->ledger->manual('2026-01-05', 'Rent', [['6900', 500], ['1000', -500]]);
        $this->b->ledger->reverse($id, '2026-01-06');
        self::assertSame(0, $this->b->ledger->balance('6900'));
        self::assertSame(500, $this->b->ledger->balance('6900', '2026-01-05'));
        $this->assertProblem('already been reversed', fn () => $this->b->ledger->reverse($id, '2026-01-06'));
    }

    public function testAccountsKeptByOtherModulesCannotBeTypedInto(): void
    {
        $this->assertProblem("can't be typed into", fn () => $this->b->ledger->manual('2026-01-05', 'x', [[Ledger::FARMERS, 500], [Ledger::BANK, -500]]));
    }
}
