<?php

/**
 * Unlimited stock: NULL/empty in DB (stock tracking not set).
 * Zero in admin list is treated as unlimited for legacy rows saved before optional stock.
 */
function stockIsUnlimited($stock_quantity): bool
{
    return $stock_quantity === null || $stock_quantity === '';
}

function stockShowsUnlimitedInAdmin($stock_quantity): bool
{
    return stockIsUnlimited($stock_quantity) || (int) $stock_quantity === 0;
}

function getStockStatus($stock_quantity): array
{
    if (stockShowsUnlimitedInAdmin($stock_quantity)) {
        return [
            'status' => 'unlimited',
            'label' => 'Unlimited',
            'class' => 'stock-unlimited',
            'units' => 'Unlimited',
        ];
    }

    $qty = (int) $stock_quantity;

    if ($qty <= 10) {
        return [
            'status' => 'low',
            'label' => 'Low Stock (' . $qty . ')',
            'class' => 'stock-low',
            'units' => $qty . ' units',
        ];
    }

    return [
        'status' => 'in',
        'label' => 'In Stock (' . $qty . ')',
        'class' => 'stock-in',
        'units' => $qty . ' units',
    ];
}

function isDigitalProductRow(array $row): bool
{
    if (!empty($row['is_digital']) && (int)$row['is_digital'] === 1) {
        return true;
    }

    $slug = strtolower(trim((string)($row['category_slug'] ?? '')));
    $digitalCategorySlugs = ['sticker', 'stickers', 'video', 'audio', 'music', 'digital'];
    if ($slug !== '' && in_array($slug, $digitalCategorySlugs, true)) {
        return true;
    }

    $digitalPath = trim((string)($row['digital_file_path'] ?? ''));
    if ($digitalPath !== '') {
        return true;
    }

    if (!empty($row['has_sticker_pack'])) {
        return true;
    }

    return false;
}

function productIsInStock($stock_quantity, bool $is_digital = false): bool
{
    if ($is_digital) {
        return true;
    }

    return stockIsUnlimited($stock_quantity) || (int) $stock_quantity > 0;
}

function sqlStockInStock(): string
{
    return '(p.stock_quantity IS NULL OR p.stock_quantity > 0 OR p.is_digital = 1)';
}

function sqlStockLowStock(): string
{
    return '(p.stock_quantity IS NOT NULL AND p.stock_quantity > 0 AND p.stock_quantity <= 10)';
}

function sqlStockOutOfStock(): string
{
    return '(p.stock_quantity IS NOT NULL AND p.stock_quantity = 0 AND p.is_digital = 0)';
}
