
<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/functions.php';

requireRole('admin');
function isInsideManoloFortich($lat, $lng) {
    return is_numeric($lat) &&
           is_numeric($lng) &&
           $lat >= 8.20 && $lat <= 8.52 &&
           $lng >= 124.72 && $lng <= 125.02;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verifyCsrf();
    $action = $_POST['action'] ?? '';
//ADD TO STORE
    if ($action === 'add_store') {

        $name = trim($_POST['store_name'] ?? '');
        $location = trim($_POST['store_location'] ?? '');

        $lat = ($_POST['latitude'] ?? '') !== ''
            ? trim($_POST['latitude'])
            : null;

        $lng = ($_POST['longitude'] ?? '') !== ''
            ? trim($_POST['longitude'])
            : null;

        if (
            $name !== '' &&
            $location !== '' &&
            (
                ($lat === null && $lng === null) ||
                (
                    $lat !== null &&
                    $lng !== null &&
                    isInsideManoloFortich($lat, $lng)
                )
            )
        ) {

            $stmt = $pdo->prepare("
                INSERT INTO stores
                (store_name, store_location, latitude, longitude)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $name,
                $location,
                $lat,
                $lng
            ]);

            logActivity(
                $pdo,
                $_SESSION['user_id'],
                currentUserEmail(),
                'add_store'
            );
        }
    }
//UPDATE STORE
    elseif ($action === 'update_store') {

        $id = (int)($_POST['store_id'] ?? 0);

        $name = trim($_POST['store_name'] ?? '');
        $location = trim($_POST['store_location'] ?? '');

        $lat = trim($_POST['latitude'] ?? '');
        $lng = trim($_POST['longitude'] ?? '');

        if (
            $id > 0 &&
            $name !== '' &&
            $location !== '' &&
            (
                ($lat === '' && $lng === '') ||
                (
                    $lat !== '' &&
                    $lng !== '' &&
                    isInsideManoloFortich($lat, $lng)
                )
            )
        ) {

            $stmt = $pdo->prepare("
                UPDATE stores
                SET store_name = ?,
                    store_location = ?,
                    latitude = ?,
                    longitude = ?
                WHERE store_id = ?
            ");

            $stmt->execute([
                $name,
                $location,
                $lat === '' ? null : $lat,
                $lng === '' ? null : $lng,
                $id
            ]);

            logActivity(
                $pdo,
                $_SESSION['user_id'],
                currentUserEmail(),
                'update_store'
            );
        }
    }


    // =====================================
    // ACTIVATE / DEACTIVATE STORE WALAON NI
    // =====================================

    elseif ($action === 'toggle_store') {

        $id = (int)($_POST['store_id'] ?? 0);

        if ($id > 0) {

            $stmt = $pdo->prepare("
                UPDATE stores
                SET store_status = IF(
                    store_status = 'active',
                    'inactive',
                    'active'
                )
                WHERE store_id = ?
            ");

            $stmt->execute([$id]);

            logActivity(
                $pdo,
                $_SESSION['user_id'],
                currentUserEmail(),
                'change_store_status'
            );
        }
    }
    // REGISTER MANAGER
elseif ($action === 'register_manager') {

    $username = trim($_POST['user_username'] ?? '');
    $email = trim($_POST['user_email'] ?? '');
    $password = $_POST['user_password'] ?? '';

    if (
        $username !== '' &&
        $email !== '' &&
        $password !== ''
    ) {

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        try {

            $stmt = $pdo->prepare("
                INSERT INTO users
                (user_username, user_email, user_password, user_role)
                VALUES (?, ?, ?, 'manager')
            ");

            $stmt->execute([
                $username,
                $email,
                $hashedPassword
            ]);

            logActivity(
                $pdo,
                $_SESSION['user_id'],
                currentUserEmail(),
                'register_manager'
            );

        } catch (PDOException $e) {

            error_log('Manager Registration Error: ' . $e->getMessage());

        }
    }
}
//ASSIGN MANAGER
    elseif ($action === 'assign_manager') {

        $storeId = (int)($_POST['store_id'] ?? 0);
        $userId = (int)($_POST['user_id'] ?? 0);

        $check = $pdo->prepare("
    SELECT user_id
    FROM users
    WHERE user_id = ?
      AND user_role = 'manager'
        ");

        $check->execute([$userId]);

        if ($storeId > 0 && $check->fetch()) {

            try {

                $stmt = $pdo->prepare("
                    INSERT INTO store_managers
                    (store_id, user_id)
                    VALUES (?, ?)
                ");

                $stmt->execute([
                    $storeId,
                    $userId
                ]);

                logActivity(
                    $pdo,
                    $_SESSION['user_id'],
                    currentUserEmail(),
                    'assign_store_manager'
                );

            } catch (PDOException $e) {

                error_log(
                    'Manager Assignment Error: ' .
                    $e->getMessage()
                );

            }
        }
    }
    header('Location: index.php');
    exit;
}
//FETCH STORES
$stores = $pdo->query("
    SELECT s.*,
        (
            SELECT sm.user_id
            FROM store_managers sm
            WHERE sm.store_id = s.store_id
            LIMIT 1
        ) AS manager_user_id
    FROM stores s
    ORDER BY s.store_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

//FETCH ACTIVE MANAGERS

$managers = $pdo->query("
    SELECT user_id, user_username, user_email
    FROM users
    WHERE user_role = 'manager'
    ORDER BY user_username
")->fetchAll(PDO::FETCH_ASSOC);

//FETCH RECENT ACTIVITIES

$activities = $pdo->query("
    SELECT *
    FROM activity_logs
    ORDER BY activity_log_created_at DESC
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>TAGAY Admin</title>

<link rel="stylesheet"
href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
</head>
<body>
<h1>TAGAY ADMINISTRATOR</h1>

<p>
    Logged in as <?= e(currentUserEmail()) ?> |
    <a href="../../auth/signout.php">Logout</a>
</p>


<h2>Register Store</h2>

<form method="POST">

    <input type="hidden"
    name="csrf_token"
    value="<?= e(csrfToken()) ?>">

    <input type="hidden"
    name="action"
    value="add_store">

    <label>Store Name</label><br>

    <input type="text"
    name="store_name"
    required>
    

    <br>

    <label>Address / Location</label><br>

    <input type="text"
    name="store_location"
    required>

    <br><br>

    <h3>Select Store Location on Map</h3>
    <div id="storeMap"
    style="height:300px;width:100%;max-width:800px;">
    </div>
    <br>

    <label>Latitude</label><br>
    <input type="number"
    step="any"
    name="latitude"
    id="latitude">
    <br>
    <label>Longitude</label><br>
    <input type="number"
    step="any"
    name="longitude"
    id="longitude">
    <br><br>
    
    <button type="submit">Add Store</button>

</form>

<h2>Register Manager</h2>

<form method="POST">

    <input type="hidden"
    name="csrf_token"
    value="<?= e(csrfToken()) ?>">

    <input type="hidden"
    name="action"
    value="register_manager">

    <label>Manager Username</label><br>
    <input type="text"
    name="user_username"
    maxlength="20"
    required>

    <br><br>

    <label>Manager Email</label><br>
    <input type="email"
    name="user_email"
    maxlength="50"
    required>

    <br><br>

    <label>Manager Password</label><br>
    <input type="password"
    name="user_password"
    required>

    <br><br>

    <button type="submit">Register Manager</button>
</form>


<h2 id="editStoreTitle" hidden>
    Update Store Information
</h2>

<form method="POST" id="editStoreForm" hidden>

    <input type="hidden"
    name="csrf_token"
    value="<?= e(csrfToken()) ?>">

    <input type="hidden"
    name="action"
    value="update_store">

    <input type="hidden"
    name="store_id"
    id="edit_store_id">

    <label>Store Name</label><br>

    <input type="text"
    name="store_name"
    id="edit_store_name"
    required>

    <br>

    <label>Address / Location</label><br>

    <input type="text"
    name="store_location"
    id="edit_store_location"
    required>
    <br><br>
    <h3>Update Store Location on Map</h3>
    <div id="editStoreMap"
    style="height:300px;width:100%;max-width:800px;">
    </div>
    <br>

    <label>Latitude</label><br>

    <input type="number"
    step="any"
    name="latitude"
    id="edit_latitude">
    <br>
    <label>Longitude</label><br>
    <input type="number"
    step="any"
    name="longitude"
    id="edit_longitude">
    <br><br>

    <button type="submit">Save Changes</button>

    <button type="button" onclick="cancelEdit()">
        Cancel
    </button>

</form>


<h2>Stores</h2>

<table border="1" cellpadding="6">

<tr>
    <th>ID</th>
    <th>Name</th>
    <th>Location</th>
    <th>Coordinates</th>
    <th>Status</th>
    <th>Manager Assignment</th>
    <th>Action</th>
</tr>

<?php foreach ($stores as $s): ?>

<tr>

    <td>
        <?= (int)$s['store_id'] ?>
    </td>

    <td>
        <?= e($s['store_name']) ?>
    </td>

    <td>
        <?= e($s['store_location']) ?>
    </td>

    <td>
        <?= e($s['latitude']) ?>,
        <?= e($s['longitude']) ?>
    </td>

    <td>
        <?= e($s['store_status']) ?>
    </td>

    <td>

        <?php if (!$s['manager_user_id']): ?>

            <form method="POST">

                <input type="hidden"
                name="csrf_token"
                value="<?= e(csrfToken()) ?>">

                <input type="hidden"
                name="action"
                value="assign_manager">

                <input type="hidden"
                name="store_id"
                value="<?= (int)$s['store_id'] ?>">

                <select name="user_id" required>

                    <option value="">
                        Select Manager
                    </option>

                    <?php foreach ($managers as $m): ?>

                        <option value="<?= (int)$m['user_id'] ?>">

                            <?= e($m['user_username']) ?>
                            (<?= e($m['user_email']) ?>)

                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit">
                    Assign
                </button>

            </form>

        <?php else: ?>

            Manager ID:
            <?= (int)$s['manager_user_id'] ?>

        <?php endif; ?>

    </td>

    <td>

        <button
            type="button"
            class="edit-store-button"
            data-id="<?= (int)$s['store_id'] ?>"
            data-name="<?= e($s['store_name']) ?>"
            data-location="<?= e($s['store_location']) ?>"
            data-lat="<?= e($s['latitude']) ?>"
            data-lng="<?= e($s['longitude']) ?>"
            onclick="editStore(this)">

            Update

        </button>

        <form method="POST">

            <input type="hidden"
            name="csrf_token"
            value="<?= e(csrfToken()) ?>">

            <input type="hidden"
            name="action"
            value="toggle_store">

            <input type="hidden"
            name="store_id"
            value="<?= (int)$s['store_id'] ?>">

            <button type="submit">

                <?= $s['store_status'] === 'active'
                    ? 'Deactivate'
                    : 'Activate' ?>

            </button>

        </form>

    </td>

</tr>

<?php endforeach; ?>

</table>

<h2>Recent Activity Logs</h2>

<table border="1" cellpadding="5">

<tr>
    <th>ID</th>
    <th>User</th>
    <th>Action</th>
    <th>Status</th>
    <th>IP</th>
    <th>Date</th>
</tr>

<?php foreach ($activities as $a): ?>

<tr>

    <td>
        <?= (int)$a['activity_log_id'] ?>
    </td>

    <td>
        <?= e($a['user_email']) ?>
    </td>

    <td>
        <?= e($a['activity_log_action']) ?>
    </td>

    <td>
        <?= e($a['activity_log_status']) ?>
    </td>

    <td>
        <?= e($a['activity_log_ip_address']) ?>
    </td>

    <td>
        <?= e($a['activity_log_created_at']) ?>
    </td>

</tr>

<?php endforeach; ?>

</table>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
//MANOLO FORTICH SETTINGS

const defaultLatitude = 8.3595;
const defaultLongitude = 124.8697;

const manoloBounds = L.latLngBounds(
    [8.20, 124.72],
    [8.52, 125.02]
);

// Check coordinates
function isInsideManoloFortich(lat, lng) {

    return Number.isFinite(Number(lat)) &&
           Number.isFinite(Number(lng)) &&
           manoloBounds.contains([
               Number(lat),
               Number(lng)
           ]);

}
//REGISTRATION MAP

const map = L.map('storeMap', {

    center: [defaultLatitude, defaultLongitude],

    zoom: 13,

    minZoom: 12,

    maxZoom: 19,

    maxBounds: manoloBounds,

    maxBoundsViscosity: 1.0

});

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {

    attribution: '&copy; OpenStreetMap contributors',

    noWrap: true

}).addTo(map);

const latitudeInput = document.getElementById('latitude');

const longitudeInput = document.getElementById('longitude');

let marker = null;

// Update registration coordinates
function updateCoordinates(lat, lng) {

    latitudeInput.value = lat.toFixed(7);

    longitudeInput.value = lng.toFixed(7);

}

// Create or move registration marker
function setRegistrationMarker(lat, lng) {

    if (!isInsideManoloFortich(lat, lng)) {

        alert(
            'Please select a location within Manolo Fortich, Bukidnon.'
        );

        return false;

    }

    const position = [lat, lng];

    if (marker) {

        marker.setLatLng(position);

    } else {

        marker = L.marker(position, {

            draggable: true

        }).addTo(map);


        marker.on('dragend', function() {

            const pos = marker.getLatLng();

            if (!isInsideManoloFortich(pos.lat, pos.lng)) {

                marker.setLatLng([
                    parseFloat(latitudeInput.value),
                    parseFloat(longitudeInput.value)
                ]);

                alert(
                    'Store locations must be within Manolo Fortich.'
                );

                return;

            }

            updateCoordinates(pos.lat, pos.lng);

        });

    }

    updateCoordinates(lat, lng);

    marker.bindPopup('Selected Store Location').openPopup();

    return true;

}

// Click registration map
map.on('click', function(e) {

    setRegistrationMarker(
        e.latlng.lat,
        e.latlng.lng
    );

});


// Manual registration coordinates
function updateMarkerFromInputs() {

    const lat = parseFloat(latitudeInput.value);

    const lng = parseFloat(longitudeInput.value);

    if (
        Number.isFinite(lat) &&
        Number.isFinite(lng)
    ) {

        setRegistrationMarker(lat, lng);

    }

}

latitudeInput.addEventListener(
    'change',
    updateMarkerFromInputs
);

longitudeInput.addEventListener(
    'change',
    updateMarkerFromInputs
);
//UPDATE STORE MAP

let editMap = null;

let editMarker = null;


// Initialize editing map
function initializeEditMap() {

    if (editMap !== null) {
        return;
    }

    editMap = L.map('editStoreMap', {

        center: [defaultLatitude, defaultLongitude],

        zoom: 13,

        minZoom: 12,

        maxZoom: 19,

        maxBounds: manoloBounds,

        maxBoundsViscosity: 1.0

    });


    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {

        attribution: '&copy; OpenStreetMap contributors',

        noWrap: true

    }).addTo(editMap);


    // Click editing map
    editMap.on('click', function(e) {

        setEditMarker(
            e.latlng.lat,
            e.latlng.lng
        );

    });

}

// Update editing coordinates
function updateEditCoordinates(lat, lng) {

    document.getElementById('edit_latitude').value =
        lat.toFixed(7);

    document.getElementById('edit_longitude').value =
        lng.toFixed(7);

}

// Create or move editing marker
function setEditMarker(lat, lng) {

    if (!isInsideManoloFortich(lat, lng)) {

        alert(
            'Please select a location within Manolo Fortich, Bukidnon.'
        );

        return false;

    }

    const position = [lat, lng];

    if (editMarker) {

        editMarker.setLatLng(position);

    } else {

        editMarker = L.marker(position, {

            draggable: true

        }).addTo(editMap);


        editMarker.on('dragend', function() {

            const pos = editMarker.getLatLng();

            if (!isInsideManoloFortich(pos.lat, pos.lng)) {

                editMarker.setLatLng([
                    parseFloat(
                        document.getElementById('edit_latitude').value
                    ),
                    parseFloat(
                        document.getElementById('edit_longitude').value
                    )
                ]);

                alert(
                    'Store locations must be within Manolo Fortich.'
                );

                return;

            }

            updateEditCoordinates(
                pos.lat,
                pos.lng
            );

        });

    }

    updateEditCoordinates(lat, lng);

    editMarker.bindPopup('Updated Store Location').openPopup();

    return true;

}
// Manual editing coordinates
function updateEditMarkerFromInputs() {

    const lat = parseFloat(
        document.getElementById('edit_latitude').value
    );

    const lng = parseFloat(
        document.getElementById('edit_longitude').value
    );

    if (
        Number.isFinite(lat) &&
        Number.isFinite(lng)
    ) {

        setEditMarker(lat, lng);

    }

}
//EDIT STORE

function editStore(button) {

    document.getElementById('editStoreTitle').hidden = false;

    document.getElementById('editStoreForm').hidden = false;


    document.getElementById('edit_store_id').value =
        button.dataset.id;

    document.getElementById('edit_store_name').value =
        button.dataset.name;

    document.getElementById('edit_store_location').value =
        button.dataset.location;

    document.getElementById('edit_latitude').value =
        button.dataset.lat;

    document.getElementById('edit_longitude').value =
        button.dataset.lng;

    initializeEditMap();


    const lat = parseFloat(button.dataset.lat);

    const lng = parseFloat(button.dataset.lng);

    if (
        isInsideManoloFortich(lat, lng)
    ) {

        setEditMarker(lat, lng);

        editMap.setView([lat, lng], 16);

    } else {

        editMap.setView(
            [defaultLatitude, defaultLongitude],
            13
        );

        if (editMarker) {

            editMap.removeLayer(editMarker);

            editMarker = null;

        }

        // Clear invalid or missing old coordinates
        document.getElementById('edit_latitude').value = '';

        document.getElementById('edit_longitude').value = '';

    }

    setTimeout(function() {

        editMap.invalidateSize();

    }, 200);

    document.getElementById('editStoreForm').scrollIntoView({

        behavior: 'smooth'

    });

}
// Coordinate listeners
document.getElementById('edit_latitude')
    .addEventListener(
        'change',
        updateEditMarkerFromInputs
    );

document.getElementById('edit_longitude')
    .addEventListener(
        'change',
        updateEditMarkerFromInputs
    );
//FORM VALIDATION

document.querySelector('form:not(#editStoreForm)')
    .addEventListener('submit', function(e) {

        const lat = latitudeInput.value.trim();

        const lng = longitudeInput.value.trim();

        if (
            (lat === '' && lng === '') ||
            (
                lat !== '' &&
                lng !== '' &&
                isInsideManoloFortich(lat, lng)
            )
        ) {

            return;

        }

        e.preventDefault();

        alert(
            'Invalid coordinates. Please select a location within Manolo Fortich, Bukidnon.'
        );

    });


document.getElementById('editStoreForm')
    .addEventListener('submit', function(e) {

        const lat = document.getElementById('edit_latitude').value.trim();

        const lng = document.getElementById('edit_longitude').value.trim();

        if (
            (lat === '' && lng === '') ||
            (
                lat !== '' &&
                lng !== '' &&
                isInsideManoloFortich(lat, lng)
            )
        ) {

            return;

        }

        e.preventDefault();

        alert(
            'Invalid coordinates. Please select a location within Manolo Fortich, Bukidnon.'
        );

    });
//CANCEL EDIT

function cancelEdit() {

    document.getElementById('editStoreForm').hidden = true;

    document.getElementById('editStoreTitle').hidden = true;

}
</script>

</body>
</html>
