
<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/functions.php';
requireRole('manager');

$stmt = $pdo->prepare("SELECT s.store_id,s.store_name,s.store_location,s.latitude,s.longitude
    FROM store_managers sm JOIN stores s ON s.store_id=sm.store_id
    WHERE sm.user_id=? AND s.store_status='active'");
$stmt->execute([$_SESSION['user_id']]);
$store = $stmt->fetch();

if (!$store) {
    http_response_code(403);
    exit('No active store is assigned to this manager. Ask the administrator.');
}

$storeId = (int)$store['store_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_product') {
        $name = trim($_POST['product_name'] ?? '');
        $brand = trim($_POST['product_brand'] ?? '');
        $category = trim($_POST['product_category'] ?? '');
        $price = filter_var($_POST['product_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $stock = filter_var($_POST['product_stock'] ?? null, FILTER_VALIDATE_INT);
        $availability = $_POST['availability'] ?? 'available';

        if ($name !== '' && $category !== '' && $price !== false && $price >= 0
            && $stock !== false && $stock >= 0
            && in_array($availability, ['available','unavailable'], true)) {
            $pdo->beginTransaction();
            try {
                $p = $pdo->prepare("INSERT INTO products (product_name,product_brand,product_category)
                    VALUES (?,?,?)");
                $p->execute([$name, $brand ?: null, $category]);
                $productId = (int)$pdo->lastInsertId();

                $sp = $pdo->prepare("INSERT INTO store_products
                    (store_id,product_id,product_price,product_stock,availability)
                    VALUES (?,?,?,?,?)");
                $sp->execute([$storeId,$productId,$price,$stock,$availability]);

                $pdo->commit();
                logActivity($pdo,$_SESSION['user_id'],currentUserEmail(),'add_product');
            } catch (Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }
    } elseif ($action === 'update_product') {
        $spId = (int)($_POST['store_product_id'] ?? 0);
        $price = filter_var($_POST['product_price'] ?? null, FILTER_VALIDATE_FLOAT);
        $stock = filter_var($_POST['product_stock'] ?? null, FILTER_VALIDATE_INT);
        $availability = $_POST['availability'] ?? '';

        if ($price !== false && $price >= 0 && $stock !== false && $stock >= 0
            && in_array($availability,['available','unavailable'],true)) {
            $stmt = $pdo->prepare("UPDATE store_products
                SET product_price=?,product_stock=?,availability=?
                WHERE store_product_id=? AND store_id=?");
            $stmt->execute([$price,$stock,$availability,$spId,$storeId]);
            logActivity($pdo,$_SESSION['user_id'],currentUserEmail(),'update_product');
        }
    } elseif ($action === 'remove_product') {
        $spId = (int)($_POST['store_product_id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM store_products
            WHERE store_product_id=? AND store_id=?");
        $stmt->execute([$spId,$storeId]);
        logActivity($pdo,$_SESSION['user_id'],currentUserEmail(),'remove_store_product');
    }

    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare("SELECT sp.*,p.product_name,p.product_brand,p.product_category
    FROM store_products sp JOIN products p ON p.product_id=sp.product_id
    WHERE sp.store_id=? ORDER BY sp.store_product_id DESC");
$stmt->execute([$storeId]);
$products = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>TAGAY Manager</title>

<!-- Leaflet CSS -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

<style>
#storeMap {
    height: 400px;
    width: 100%;
    max-width: 800px;
    border: 1px solid #ccc;
}
</style>

</head>
<body>

<h1>Store Manager: <?= e($store['store_name']) ?></h1>
<p><a href="../../auth/signout.php">Sign Out</a></p>

<h2>My Store Location</h2>

<p><strong>Store:</strong> <?= e($store['store_name']) ?></p>
<p><strong>Address:</strong> <?= e($store['store_location']) ?></p>

<?php if (
    $store['latitude'] !== null &&
    $store['longitude'] !== null &&
    $store['latitude'] !== '' &&
    $store['longitude'] !== '' &&
    is_numeric($store['latitude']) &&
    is_numeric($store['longitude']) &&
    (float)$store['latitude'] >= -90 &&
    (float)$store['latitude'] <= 90 &&
    (float)$store['longitude'] >= -180 &&
    (float)$store['longitude'] <= 180
): ?>

<p><strong>Latitude:</strong> <?= e($store['latitude']) ?></p>
<p><strong>Longitude:</strong> <?= e($store['longitude']) ?></p>

<div id="storeMap"></div>

<?php else: ?>

<p>Store coordinates have not been registered yet. Please contact the administrator.</p>

<?php endif; ?>

<h2>Add product to my store</h2>

<form method="POST">
<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
<input type="hidden" name="action" value="add_product">

<label>Product name</label><br>
<input name="product_name" required><br>

<label>Brand</label><br>
<input name="product_brand"><br>

<label>Category</label><br>
<input name="product_category" required><br>

<label>Price</label><br>
<input type="number" step="0.01" min="0" name="product_price" required><br>

<label>Stock</label><br>
<input type="number" min="0" name="product_stock" required><br>

<label>Availability</label><br>
<select name="availability">
<option value="available">Available</option>
<option value="unavailable">Unavailable</option>
</select><br><br>

<button>Add Product</button>
</form>

<h2>My store products</h2>

<table border="1" cellpadding="6">
<tr>
<th>Product</th>
<th>Brand</th>
<th>Category</th>
<th>Price</th>
<th>Stock</th>
<th>Availability</th>
<th>Actions</th>
</tr>

<?php foreach ($products as $p): ?>
<tr>
<td><?= e($p['product_name']) ?></td>
<td><?= e($p['product_brand']) ?></td>
<td><?= e($p['product_category']) ?></td>
<td><?= number_format((float)$p['product_price'],2) ?></td>
<td><?= (int)$p['product_stock'] ?></td>
<td><?= e($p['availability']) ?></td>

<td>
<form method="POST">
<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
<input type="hidden" name="store_product_id" value="<?= (int)$p['store_product_id'] ?>">
<input type="hidden" name="action" value="update_product">

<input type="number" step="0.01" min="0" name="product_price"
value="<?= e($p['product_price']) ?>" required>

<input type="number" min="0" name="product_stock"
value="<?= (int)$p['product_stock'] ?>" required>

<select name="availability">
<option value="available" <?= $p['availability']==='available'?'selected':'' ?>>Available</option>
<option value="unavailable" <?= $p['availability']==='unavailable'?'selected':'' ?>>Unavailable</option>
</select>

<button>Update</button>
</form>

<form method="POST" onsubmit="return confirm('Remove this product from your store?')">
<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
<input type="hidden" name="store_product_id" value="<?= (int)$p['store_product_id'] ?>">
<input type="hidden" name="action" value="remove_product">
<button>Remove</button>
</form>
</td>
</tr>
<?php endforeach; ?>
</table>

<?php if (
    $store['latitude'] !== null &&
    $store['longitude'] !== null &&
    $store['latitude'] !== '' &&
    $store['longitude'] !== '' &&
    is_numeric($store['latitude']) &&
    is_numeric($store['longitude']) &&
    (float)$store['latitude'] >= -90 &&
    (float)$store['latitude'] <= 90 &&
    (float)$store['longitude'] >= -180 &&
    (float)$store['longitude'] <= 180
): ?>

<!-- Leaflet JavaScript -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
const latitude = <?= json_encode((float)$store['latitude']) ?>;
const longitude = <?= json_encode((float)$store['longitude']) ?>;

const map = L.map('storeMap').setView([latitude, longitude], 16);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors'
}).addTo(map);

L.marker([latitude, longitude])
    .addTo(map)
    .bindPopup(
        '<strong><?= e($store['store_name']) ?></strong><br>' +
        '<?= e($store['store_location']) ?>'
    )
    .openPopup();
</script>

<?php endif; ?>

</body>
</html>
