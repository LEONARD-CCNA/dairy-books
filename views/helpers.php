<?php
declare(strict_types=1);

use DairyBooks\Money;

function e(string|int|null $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES);
}

function money(int $minor, string $currency = Money::BASE): string
{
    return '<span class="num' . ($minor < 0 ? ' neg' : '') . '">' . e(Money::format($minor, $currency)) . '</span>';
}

/** @param list<array<string,mixed>> $rows */
function options(array $rows, string $value, callable $label): string
{
    return implode('', array_map(fn ($r) => '<option value="' . e($r[$value]) . '">' . e($label($r)) . '</option>', $rows));
}

function field(string $label, string $name, string $type = 'text', string $value = '', string $more = ''): string
{
    return '<label>' . e($label) . '<input name="' . e($name) . '" type="' . e($type) . '" value="' . e($value) . '" ' . $more . ' required></label>';
}
