
<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/functions.php';
requireRole('user');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'rate_store') {
        $storeId = (int)($_POST['store_id'] ?? 0);
        $rating = (int)($_POST['rating_value'] ?? 0);
        $comment = trim($_POST['rating_comment'] ?? '');

        if ($storeId > 0 && $rating >= 1 && $rating <= 5 && mb_strlen($comment) <= 500) {
            $check = $pdo->prepare("SELECT store_id FROM stores WHERE store_id=? AND store_status='active'");
            $check->execute([$storeId]);

            if ($check->fetch()) {
                $stmt = $pdo->prepare("INSERT INTO ratings
                    (user_id,store_id,rating_value,rating_comment) VALUES (?,?,?,?)
                    ON DUPLICATE KEY UPDATE rating_value=VALUES(rating_value),
                    rating_comment=VALUES(rating_comment),rating_updated_at=CURRENT_TIMESTAMP");

                $stmt->execute([$_SESSION['user_id'],$storeId,$rating,$comment ?: null]);

                logActivity($pdo,$_SESSION['user_id'],currentUserEmail(),'submit_store_rating');
            }
        }

    } elseif ($action === 'add_favorite') {
        $spId = (int)($_POST['store_product_id'] ?? 0);

        $stmt = $pdo->prepare("INSERT IGNORE INTO favorites (user_id,store_product_id)
            SELECT ?,sp.store_product_id FROM store_products sp
            JOIN stores s ON s.store_id=sp.store_id
            WHERE sp.store_product_id=? AND s.store_status='active'");

        $stmt->execute([$_SESSION['user_id'],$spId]);

        logActivity($pdo,$_SESSION['user_id'],currentUserEmail(),'add_favorite');

    } elseif ($action === 'remove_favorite') {
        $favoriteId = (int)($_POST['favorite_id'] ?? 0);

        $stmt = $pdo->prepare("DELETE FROM favorites WHERE favorite_id=? AND user_id=?");
        $stmt->execute([$favoriteId,$_SESSION['user_id']]);

        logActivity($pdo,$_SESSION['user_id'],currentUserEmail(),'remove_favorite');
    }

    header('Location: index.php');
    exit;
}

// GET ACTIVE STORES
$stores = $pdo->query("SELECT s.store_id,s.store_name,s.store_location,s.latitude,s.longitude,
    COALESCE(ROUND(AVG(r.rating_value),1),0) average_rating,
    COUNT(r.rating_id) total_ratings
    FROM stores s LEFT JOIN ratings r ON r.store_id=s.store_id
    WHERE s.store_status='active'
    GROUP BY s.store_id ORDER BY s.store_name")->fetchAll();

// GET STORE PRODUCTS
$products = $pdo->query("SELECT sp.store_product_id,sp.store_id,
    sp.product_price,sp.product_stock,sp.availability,
    p.product_name,p.product_brand,p.product_category,
    s.store_name,s.store_location
    FROM store_products sp
    JOIN products p ON p.product_id=sp.product_id
    JOIN stores s ON s.store_id=sp.store_id
    WHERE s.store_status='active'
    ORDER BY s.store_name,p.product_name")->fetchAll();

// GET USER FAVORITES
$stmt = $pdo->prepare("SELECT f.favorite_id,p.product_name,s.store_name,sp.product_price
    FROM favorites f
    JOIN store_products sp ON sp.store_product_id=f.store_product_id
    JOIN products p ON p.product_id=sp.product_id
    JOIN stores s ON s.store_id=sp.store_id
    WHERE f.user_id=? ORDER BY f.favorite_created_at DESC");

$stmt->execute([$_SESSION['user_id']]);
$favorites = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>TAGAY</title>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

<style>
#storeMap {
    height: 480px;
    width: 100%;
}

#storeProducts {
    margin-top: 20px;
}

.store-product-table {
    border-collapse: collapse;
    width: 100%;
}

.store-product-table th,
.store-product-table td {
    border: 1px solid #ccc;
    padding: 8px;
    text-align: left;
}
</style>

</head>

<body>

<h1>TAGAY - Find Beverage Stores</h1>

<p>
Welcome, <?= e($_SESSION['user_username']) ?> |
<a href="../../auth/signout.php">Sign Out</a>
</p>

<!-- STORE MAP -->
<h2>Store Locations Map</h2>

<p>Click a store marker on the map to view its details and available products.</p>

<div id="storeMap"></div>

<!-- SELECTED STORE PRODUCTS -->
<h2>Store Products</h2>

<div id="storeProducts">
    <p>Select a store marker on the map and click View Products to see its available products.</p>
</div>

<!-- REGISTERED STORES -->
<h2>Registered Stores</h2>

<table border="1" cellpadding="6">
<tr>
<th>Store</th>
<th>Location</th>
<th>Map coordinates</th>
<th>Average rating</th>
<th>Ratings</th>
<th>Rate this store</th>
</tr>

<?php foreach ($stores as $s): ?>
<tr>

<td><?= e($s['store_name']) ?></td>
<td><?= e($s['store_location']) ?></td>
<td><?= e($s['latitude']) ?>, <?= e($s['longitude']) ?></td>
<td><?= e($s['average_rating']) ?>/5</td>
<td><?= (int)$s['total_ratings'] ?></td>

<td>
<form method="POST">

<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
<input type="hidden" name="action" value="rate_store">
<input type="hidden" name="store_id" value="<?= (int)$s['store_id'] ?>">

<select name="rating_value">
<option value="5">5 - Excellent</option>
<option value="4">4 - Very good</option>
<option value="3">3 - Good</option>
<option value="2">2 - Fair</option>
<option value="1">1 - Poor</option>
</select>

<input name="rating_comment" maxlength="500" placeholder="Optional comment">

<button>Submit rating</button>

</form>
</td>

</tr>
<?php endforeach; ?>
</table>

<!-- ALL AVAILABLE STORE PRODUCTS -->
<h2>Available Store Products</h2>

<table border="1" cellpadding="6">

<tr>
<th>Store</th>
<th>Product</th>
<th>Brand</th>
<th>Category</th>
<th>Price</th>
<th>Stock</th>
<th>Availability</th>
<th>Favorite</th>
</tr>

<?php foreach ($products as $p): ?>
<?php if ($p['availability'] !== 'available') continue; ?>

<tr>

<td><?= e($p['store_name']) ?></td>
<td><?= e($p['product_name']) ?></td>
<td><?= e($p['product_brand']) ?></td>
<td><?= e($p['product_category']) ?></td>
<td><?= number_format((float)$p['product_price'],2) ?></td>
<td><?= (int)$p['product_stock'] ?></td>
<td><?= e($p['availability']) ?></td>

<td>
<form method="POST">

<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
<input type="hidden" name="action" value="add_favorite">
<input type="hidden" name="store_product_id" value="<?= (int)$p['store_product_id'] ?>">

<button>Save favorite</button>

</form>
</td>

</tr>

<?php endforeach; ?>

</table>

<!-- MY FAVORITES -->
<h2>My Favorites</h2>

<table border="1" cellpadding="6">

<tr>
<th>Product</th>
<th>Store</th>
<th>Price</th>
<th>Action</th>
</tr>

<?php foreach ($favorites as $f): ?>

<tr>

<td><?= e($f['product_name']) ?></td>
<td><?= e($f['store_name']) ?></td>
<td><?= number_format((float)$f['product_price'],2) ?></td>

<td>
<form method="POST">

<input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
<input type="hidden" name="action" value="remove_favorite">
<input type="hidden" name="favorite_id" value="<?= (int)$f['favorite_id'] ?>">

<button>Remove</button>

</form>
</td>

</tr>

<?php endforeach; ?>

</table>

<!-- LEAFLET MAP -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>

// STORE DATA FROM PHP
const stores = <?= json_encode($stores, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

const products = <?= json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

// INITIALIZE MAP
const map = L.map('storeMap').setView([8.3595, 124.8697], 14);

// OPENSTREETMAP
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors'
}).addTo(map);

// DISPLAY PRODUCTS OF SELECTED STORE
function showStoreProducts(storeId, storeName) {

    const container = document.getElementById('storeProducts');

    container.replaceChildren();

    const heading = document.createElement('h3');
    heading.textContent = 'Available Products - ' + storeName;

    container.appendChild(heading);

    const availableProducts = products.filter(product =>
        Number(product.store_id) === Number(storeId) &&
        product.availability === 'available'
    );

    if (availableProducts.length === 0) {

        const message = document.createElement('p');
        message.textContent = 'No available products in this store.';

        container.appendChild(message);
        return;
    }

    const table = document.createElement('table');
    table.className = 'store-product-table';

    const header = document.createElement('tr');

    ['Product', 'Brand', 'Category', 'Price', 'Stock'].forEach(title => {

        const th = document.createElement('th');
        th.textContent = title;

        header.appendChild(th);
    });

    table.appendChild(header);

    availableProducts.forEach(product => {

        const row = document.createElement('tr');

        const values = [
            product.product_name,
            product.product_brand || 'Not specified',
            product.product_category,
            '₱' + Number(product.product_price).toFixed(2),
            product.product_stock
        ];

        values.forEach(value => {

            const td = document.createElement('td');
            td.textContent = value;

            row.appendChild(td);
        });

        table.appendChild(row);
    });

    container.appendChild(table);

    container.scrollIntoView({
        behavior: 'smooth',
        block: 'start'
    });
}

// DISPLAY STORE MARKERS
const markers = [];

stores.forEach(store => {

    if (
        store.latitude === null ||
        store.longitude === null ||
        store.latitude === '' ||
        store.longitude === ''
    ) {
        return;
    }

    const latitude = Number(store.latitude);
    const longitude = Number(store.longitude);

    if (
        !Number.isFinite(latitude) ||
        !Number.isFinite(longitude) ||
        latitude < -90 || latitude > 90 ||
        longitude < -180 || longitude > 180
    ) {
        return;
    }

    const marker = L.marker([latitude, longitude]).addTo(map);

    // POPUP CONTENT
    const popup = document.createElement('div');

    const name = document.createElement('strong');
    name.textContent = store.store_name;

    const location = document.createElement('p');
    location.textContent = store.store_location || 'Location not specified';

    const rating = document.createElement('p');
    rating.textContent =
        'Rating: ' + store.average_rating +
        '/5 (' + store.total_ratings + ' ratings)';

    // VIEW PRODUCTS BUTTON
    const button = document.createElement('button');
    button.textContent = 'View Products';

    button.addEventListener('click', function() {

        showStoreProducts(store.store_id, store.store_name);

    });

    popup.append(name, location, rating, button);

    marker.bindPopup(popup);

    markers.push(marker);

});

// AUTOMATICALLY FIT MAP TO STORE LOCATIONS
if (markers.length > 0) {

    const group = L.featureGroup(markers);

    map.fitBounds(group.getBounds().pad(0.15));

}

</script>

</body>
</html>
