<?php
declare(strict_types=1);
session_start();

function e(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function dollars(int $cents): string {
    return number_format($cents / 100, 2);
}
function integerField(string $key): int {
    $value = filter_var($_POST[$key] ?? '', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 1000000]
    ]);
    if ($value === false) {
        throw new InvalidArgumentException('Enter a whole number between 0 and 1,000,000.');
    }
    return $value;
}

$directory = dirname(__DIR__) . '/data';
if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
    throw new RuntimeException('Could not create the data directory.');
}
$db = new PDO('sqlite:' . $directory . '/inventory.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);
$db->exec('CREATE TABLE IF NOT EXISTS products (
    id INTEGER PRIMARY KEY,
    sku TEXT NOT NULL COLLATE NOCASE UNIQUE,
    name TEXT NOT NULL,
    quantity INTEGER NOT NULL CHECK(quantity >= 0),
    reorder_level INTEGER NOT NULL CHECK(reorder_level >= 0),
    price_cents INTEGER NOT NULL CHECK(price_cents >= 0)
)');
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$error = '';
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);
$form = ['id' => 0, 'sku' => '', 'name' => '', 'quantity' => 0,
    'reorder_level' => 5, 'price_cents' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $token = $_POST['csrf'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) {
            throw new InvalidArgumentException('Invalid form token. Refresh and try again.');
        }
        $action = $_POST['action'] ?? '';
        $id = integerField('id');
        if ($action === 'delete') {
            if ($id === 0) {
                throw new InvalidArgumentException('Select a product to delete.');
            }
            $stmt = $db->prepare('DELETE FROM products WHERE id = ?');
            $stmt->execute([$id]);
            $_SESSION['flash'] = 'Product removed.';
        } elseif ($action === 'save') {
            $sku = strtoupper(trim((string)($_POST['sku'] ?? '')));
            $name = trim((string)($_POST['name'] ?? ''));
            $quantity = integerField('quantity');
            $reorder = integerField('reorder_level');
            $price = trim((string)($_POST['price'] ?? ''));
            if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,31}$/D', $sku)) {
                throw new InvalidArgumentException('Use a SKU of 1–32 letters, numbers, hyphens or underscores.');
            }
            if ($name === '' || strlen($name) > 100) {
                throw new InvalidArgumentException('Enter a product name of 1–100 bytes.');
            }
            if (!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', $price)) {
                throw new InvalidArgumentException('Enter a nonnegative price with at most two decimal places.');
            }
            $parts = explode('.', $price, 2);
            $cents = (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '', 2, '0');
            $form = ['id' => $id, 'sku' => $sku, 'name' => $name,
                'quantity' => $quantity, 'reorder_level' => $reorder, 'price_cents' => $cents];
            if ($id > 0) {
                $stmt = $db->prepare('UPDATE products SET sku=?, name=?, quantity=?, reorder_level=?, price_cents=? WHERE id=?');
                $stmt->execute([$sku, $name, $quantity, $reorder, $cents, $id]);
            } else {
                $stmt = $db->prepare('INSERT INTO products (sku,name,quantity,reorder_level,price_cents) VALUES (?,?,?,?,?)');
                $stmt->execute([$sku, $name, $quantity, $reorder, $cents]);
            }
            $_SESSION['flash'] = 'Product saved.';
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }
        header('Location: /', true, 303);
        exit;
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    } catch (PDOException $ex) {
        $error = ($ex->errorInfo[1] ?? null) === 19
            ? 'The SKU already exists or the data is invalid.'
            : 'Could not save changes.';
    }
} elseif (isset($_GET['edit'])) {
    $id = filter_var($_GET['edit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id !== false) {
        $stmt = $db->prepare('SELECT * FROM products WHERE id=?');
        $stmt->execute([$id]);
        $form = $stmt->fetch() ?: $form;
    }
}

$q = trim(substr((string)($_GET['q'] ?? ''), 0, 100));
$low = isset($_GET['low']) && $_GET['low'] === '1';
$search = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
$sql = "SELECT * FROM products WHERE (sku LIKE ? ESCAPE '!' OR name LIKE ? ESCAPE '!')";
if ($low) {
    $sql .= ' AND quantity <= reorder_level';
}
$stmt = $db->prepare($sql . ' ORDER BY name, sku');
$stmt->execute([$search, $search]);
$products = $stmt->fetchAll();
$summary = $db->query('SELECT COUNT(*) AS products, COALESCE(SUM(quantity),0) AS units,
    COALESCE(SUM(quantity * price_cents),0) AS value,
    COALESCE(SUM(CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END),0) AS low
    FROM products')->fetch();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inventory Manager</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f5f7;color:#1f2937;font:16px system-ui,sans-serif}
main{max-width:1120px;margin:auto;padding:24px}h1,h2{margin-top:0}section{background:white;border:1px solid #dce1e7;border-radius:10px;padding:20px;margin:16px 0}
.metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}.metric{padding:12px;background:#edf2f8;border-radius:6px}.metric strong{display:block;font-size:1.5rem}
form.fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:12px;align-items:end}label{display:block;font-weight:600}input:not([type=checkbox]){display:block;width:100%;padding:9px;margin-top:4px;border:1px solid #aab4c1;border-radius:5px;font:inherit}
button,a.button{background:#24558a;color:white;border:0;border-radius:5px;padding:9px 14px;font:inherit;text-decoration:none;cursor:pointer}a{color:#24558a}.delete{background:#922b31}.scroll{overflow-x:auto}table{border-collapse:collapse;width:100%;margin-top:16px}th,td{padding:10px;border-bottom:1px solid #e4e7eb;text-align:left;white-space:nowrap}.warn{color:#922b31;font-weight:700}.error{color:#922b31}.success{color:#14643e}.actions{display:flex;gap:8px;align-items:center}.actions form{margin:0}
</style>
</head>
<body><main>
<h1>Inventory Manager</h1>
<p>Track products, inventory value and reorder levels.</p>
<?php if ($error !== ''): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($flash !== ''): ?><p class="success" role="status"><?= e($flash) ?></p><?php endif; ?>
<section class="metrics" aria-label="Inventory summary">
<div class="metric">Products<strong><?= e($summary['products']) ?></strong></div>
<div class="metric">Units<strong><?= e($summary['units']) ?></strong></div>
<div class="metric">Low stock<strong><?= e($summary['low']) ?></strong></div>
<div class="metric">Stock value<strong>$<?= e(dollars((int)$summary['value'])) ?></strong></div>
</section>
<section>
<h2><?= $form['id'] ? 'Edit product' : 'Add product' ?></h2>
<form method="post" class="fields">
<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= e($form['id']) ?>">
<label>SKU<input name="sku" maxlength="32" required value="<?= e($form['sku']) ?>"></label>
<label>Name<input name="name" maxlength="100" required value="<?= e($form['name']) ?>"></label>
<label>Quantity<input type="number" name="quantity" min="0" max="1000000" required value="<?= e($form['quantity']) ?>"></label>
<label>Reorder level<input type="number" name="reorder_level" min="0" max="1000000" required value="<?= e($form['reorder_level']) ?>"></label>
<label>Unit price ($)<input type="number" name="price" min="0" max="999999.99" step=".01" required value="<?= e(number_format($form['price_cents']/100, 2, '.', '')) ?>"></label>
<button>Save product</button>
<?php if ($form['id']): ?><a href="/">Cancel edit</a><?php endif; ?>
</form>
</section>
<section>
<h2>Products</h2>
<form method="get" class="fields">
<label>Search<input name="q" value="<?= e($q) ?>" placeholder="SKU or name"></label>
<label><input type="checkbox" name="low" value="1" <?= $low ? 'checked' : '' ?>> Low stock only</label>
<button>Filter</button><a href="/">Clear</a>
</form>
<div class="scroll"><table>
<thead><tr><th>SKU</th><th>Product</th><th>Stock</th><th>Reorder level</th><th>Price</th><th>Value</th><th>Actions</th></tr></thead>
<tbody>
<?php foreach ($products as $p): ?>
<tr><td><?= e($p['sku']) ?></td><td><?= e($p['name']) ?></td><td class="<?= $p['quantity'] <= $p['reorder_level'] ? 'warn' : '' ?>"><?= e($p['quantity']) ?><?= $p['quantity'] <= $p['reorder_level'] ? ' (low)' : '' ?></td><td><?= e($p['reorder_level']) ?></td><td>$<?= e(dollars($p['price_cents'])) ?></td><td>$<?= e(dollars($p['quantity'] * $p['price_cents'])) ?></td>
<td><div class="actions"><a href="?edit=<?= e($p['id']) ?>">Edit</a><form method="post" onsubmit="return confirm('Remove this product?')"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><button class="delete">Delete</button></form></div></td></tr>
<?php endforeach; ?>
<?php if (!$products): ?><tr><td colspan="7">No products found.</td></tr><?php endif; ?>
</tbody></table></div>
</section>
</main></body></html>
