# PHP Inventory Manager

A new practice project for learning business-oriented PHP development: manage a small product catalog, track quantities and flag items that need restocking.

## Run locally

Requires PHP 8.2+ with PDO SQLite enabled. From this directory:

```sh
php -S localhost:8000 -t public
```

Open http://localhost:8000. The application creates a local SQLite database in `data/` on first launch. The database is outside the web root and ignored by Git.

## Features

- Create, edit and delete inventory items with unique SKUs.
- Search by SKU or product name; filter low-stock items.
- View stock totals, inventory value and reorder warnings.
- Server-side validation, parameterized SQL, escaped HTML, CSRF tokens and POST/redirect/GET.

## Scope

This is a local learning project, not a production inventory system. It has no user accounts, role permissions or deployment configuration. Do not expose it to the public internet without adding those controls. GitHub Pages does not execute PHP.

## Manual checks

1. Create an item with SKU DEMO-01, quantity 3, reorder level 5, and price 12.99.
2. Check that it is flagged for reorder and its value is $38.97.
3. Search for DEMO-01; enable the low-stock filter.
4. Edit quantity to 10 and confirm the reorder warning clears.
5. Attempt a duplicate SKU and a negative price; both should be rejected.
6. Delete the item and confirm it is removed.
