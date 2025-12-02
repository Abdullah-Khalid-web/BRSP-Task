<?php
include('header.php');
if ($role == 'user' || $role == 'viewer') {
    header('Location: access_denied.php');
    exit();
}
include('nav.php');
include('sidebar.php');

$user_id = $_SESSION['user_id'] ?? null;
$sql11 = "SELECT * FROM users WHERE id = ?";
$stmt11 = $conn->prepare($sql11);
$stmt11->execute([$user_id]);
$user = $stmt11->fetch(PDO::FETCH_ASSOC);
$company_id = $user['company_id'];

// Initialize variables
$error = '';
$success = '';

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(isset($_POST['add_product'])) {
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        $unit = trim($_POST['unit']);
        $type = $_POST['type'];
        $price = floatval($_POST['price']);
        
        // Handle image upload
        $image_path = '';
        if(isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $target_dir = "uploads/products/";
            if(!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            $image_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $image_name = uniqid() . '.' . $image_ext;
            $target_file = $target_dir . $image_name;
            
            if(move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                $image_path = $target_file;
            }
        }

        // Validate inputs
        if(empty($name) || empty($type)) {
            $error = "Product name and type are required.";
        } else {
            try {
                // Check if product already exists
                $sql = "SELECT id FROM products WHERE name = ? AND company_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->execute([$name, $company_id]);
                
                if($stmt->rowCount() > 0) {
                    $error = "Product with this name already exists.";
                } else {
                    // Insert product
                    $sql = "INSERT INTO products (company_id, name, description, image, unit, type, price, status) 
                            VALUES (?, ?, ?, ?, ?, ?, ?, 'active')";
                    $stmt = $conn->prepare($sql);
                    
                    if($stmt->execute([$company_id, $name, $description, $image_path, $unit, $type, $price])) {
                        $product_id = $conn->lastInsertId();
                        $success = "Product added successfully.";
                        
                        // Handle ingredients if this is a finished product with ingredients
                        if($type == 'finished' && isset($_POST['ingredient_product_id'])) {
                            $ingredient_ids = $_POST['ingredient_product_id'];
                            $quantities = $_POST['ingredient_quantity'];
                            $units = $_POST['ingredient_unit'];
                            
                            for($i = 0; $i < count($ingredient_ids); $i++) {
                                if(!empty($ingredient_ids[$i]) && !empty($quantities[$i])) {
                                    $sql_ing = "INSERT INTO ingredient (company_id, product_id, ingredient_product_id, quantity_required, unit) 
                                               VALUES (?, ?, ?, ?, ?)";
                                    $stmt_ing = $conn->prepare($sql_ing);
                                    $stmt_ing->execute([$company_id, $product_id, $ingredient_ids[$i], $quantities[$i], $units[$i]]);
                                }
                            }
                            $success .= " Recipe added successfully.";
                        }
                    } else {
                        $error = "Error adding product.";
                    }
                }
            } catch(PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    }
}

// Get existing RAW products for ingredient selection (only raw materials can be ingredients)
$sql_raw_products = "SELECT id, name, unit FROM products WHERE company_id = ? AND type = 'raw' AND status = 'active'";
$stmt_raw_products = $conn->prepare($sql_raw_products);
$stmt_raw_products->execute([$company_id]);
$raw_products = $stmt_raw_products->fetchAll();
?>

<!--begin::App Main-->
<main class="app-main products-page bg-body-secondary">
    <div class="container-fluid">
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box">
                    <h4 class="page-title">Product Management</h4>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Product Form -->
            <div class="">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Add New Product</h5>
                    </div>
                    <div class="card-body">
                        <?php if($error): ?>
                            <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error); ?></div>
                        <?php endif; ?>
                        <?php if($success): ?>
                            <div class="alert alert-success" role="alert"><?php echo htmlspecialchars($success); ?></div>
                        <?php endif; ?>

                        <form method="POST" action="" enctype="multipart/form-data" id="productForm">
                            <input type="hidden" name="add_product" value="1">
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="name" class="form-label">Product Name *</label>
                                    <input type="text" class="form-control" id="name" name="name" required>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="type" class="form-label">Product Type *</label>
                                    <select class="form-select" id="type" name="type" required onchange="toggleIngredientsSection()">
                                        <option value="">Select Type</option>
                                        <option value="raw">Raw Material (Ingredient)</option>
                                        <option value="finished">Finished Product</option>
                                        <option value="semi_finished">Semi-Finished</option>
                                    </select>
                                </div>
                                
                                <div class="col-12">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="2"></textarea>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="unit" class="form-label">Unit</label>
                                    <select class="form-select" id="unit" name="unit">
                                        <option value="">Select Unit</option>
                                        <option value="kg">Kilogram (kg)</option>
                                        <option value="g">Gram (g)</option>
                                        <option value="piece">Piece</option>
                                        <option value="pack">Pack</option>
                                        <option value="liter">Liter</option>
                                        <option value="ml">Milliliter (ml)</option>
                                        <option value="box">Box</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-6">
                                    <label for="price" class="form-label">Price</label>
                                    <input type="number" class="form-control" id="price" name="price" step="0.01" min="0" value="0">
                                </div>
                                
                                <div class="col-12">
                                    <label for="image" class="form-label">Product Image</label>
                                    <input type="file" class="form-control" id="image" name="image" accept="image/*">
                                </div>
                                
                                <!-- Ingredients Section - Only show for finished products -->
                                <div class="col-12" id="ingredientsSection" style="display: none;">
                                    <div class="border p-3 rounded">
                                        <h6 class="mb-3">Product Recipe (Ingredients Required)</h6>
                                        <small class="text-muted d-block mb-2">Select raw materials needed to make this product</small>
                                        <div id="ingredientsContainer">
                                            <div class="ingredient-row row g-2 mb-2">
                                                <div class="col-md-5">
                                                    <select class="form-select ingredient-product" name="ingredient_product_id[]">
                                                        <option value="">Select Raw Material</option>
                                                        <?php foreach($raw_products as $prod): ?>
                                                            <option value="<?php echo $prod['id']; ?>">
                                                                <?php echo htmlspecialchars($prod['name']); ?> (<?php echo htmlspecialchars($prod['unit']); ?>)
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="col-md-3">
                                                    <input type="number" class="form-control" name="ingredient_quantity[]" placeholder="Qty per unit" step="0.01" min="0">
                                                </div>
                                                <div class="col-md-3">
                                                    <input type="text" class="form-control" name="ingredient_unit[]" placeholder="Unit">
                                                </div>
                                                <div class="col-md-1">
                                                    <button type="button" class="btn btn-danger btn-sm remove-ingredient" disabled>×</button>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-outline-primary btn-sm mt-2" id="addIngredient">
                                            + Add More Ingredients
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary">Add Product</button>
                                    <button type="reset" class="btn btn-secondary">Reset</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <br>
            <br>
            <!-- Products List -->
            <div class="mt-4 col-12">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title">Existing Products</h5>
                        <div>
                            <a href="stock_in.php" class="btn btn-info btn-sm">Add Stock</a>
                            <a href="sales.php" class="btn btn-success btn-sm">Make Sale</a>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Type</th>
                                        <th>Unit</th>
                                        <th>Price</th>
                                        <th>Stock</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $sql_products_list = "SELECT p.*, 
                                        COALESCE(SUM(s.current_quantity), 0) as total_stock
                                        FROM products p 
                                        LEFT JOIN stock s ON p.id = s.product_id AND p.company_id = s.company_id
                                        WHERE p.company_id = ? AND p.status = 'active'
                                        GROUP BY p.id
                                        ORDER BY p.type, p.name";
                                    $stmt_products_list = $conn->prepare($sql_products_list);
                                    $stmt_products_list->execute([$company_id]);
                                    $products_list = $stmt_products_list->fetchAll();
                                    
                                    foreach($products_list as $product):
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <?php if($product['image']): ?>
                                                    <img src="<?php echo htmlspecialchars($product['image']); ?>" class="rounded me-2" width="40" height="40">
                                                <?php endif; ?>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                                    <?php if($product['type'] == 'raw'): ?>
                                                        <span class="badge bg-warning ms-1">Raw Material</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $product['type'] == 'raw' ? 'warning' : 
                                                     ($product['type'] == 'finished' ? 'success' : 'primary'); 
                                            ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $product['type'])); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($product['unit']); ?></td>
                                        <td>$<?php echo number_format($product['price'], 2); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $product['total_stock'] > 0 ? 'success' : 'danger'; ?>">
                                                <?php echo number_format($product['total_stock'], 2); ?> <?php echo htmlspecialchars($product['unit']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="btn-group btn-group-sm">
                                                <a href="edit_product.php?id=<?php echo $product['id']; ?>" class="btn btn-outline-primary">Edit</a>
                                                <a href="stock_in.php?product_id=<?php echo $product['id']; ?>" class="btn btn-outline-success">Stock</a>
                                                <?php if($product['type'] == 'finished'): ?>
                                                    <a href="product_ingredients.php?id=<?php echo $product['id']; ?>" class="btn btn-outline-info">Recipe</a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
function toggleIngredientsSection() {
    const type = document.getElementById('type').value;
    const ingredientsSection = document.getElementById('ingredientsSection');
    
    if(type === 'finished') {
        ingredientsSection.style.display = 'block';
    } else {
        ingredientsSection.style.display = 'none';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const ingredientsContainer = document.getElementById('ingredientsContainer');
    const addIngredientBtn = document.getElementById('addIngredient');
    
    // Add ingredient row
    addIngredientBtn.addEventListener('click', function() {
        const newRow = document.createElement('div');
        newRow.className = 'ingredient-row row g-2 mb-2';
        newRow.innerHTML = `
            <div class="col-md-5">
                <select class="form-select ingredient-product" name="ingredient_product_id[]">
                    <option value="">Select Raw Material</option>
                    <?php foreach($raw_products as $prod): ?>
                        <option value="<?php echo $prod['id']; ?>">
                            <?php echo htmlspecialchars($prod['name']); ?> (<?php echo htmlspecialchars($prod['unit']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <input type="number" class="form-control" name="ingredient_quantity[]" placeholder="Qty per unit" step="0.01" min="0">
            </div>
            <div class="col-md-3">
                <input type="text" class="form-control" name="ingredient_unit[]" placeholder="Unit">
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-danger btn-sm remove-ingredient">×</button>
            </div>
        `;
        ingredientsContainer.appendChild(newRow);
        updateRemoveButtons();
    });
    
    // Remove ingredient row
    function updateRemoveButtons() {
        const removeButtons = document.querySelectorAll('.remove-ingredient');
        removeButtons.forEach(button => {
            button.addEventListener('click', function() {
                if(document.querySelectorAll('.ingredient-row').length > 1) {
                    this.closest('.ingredient-row').remove();
                }
            });
            button.disabled = document.querySelectorAll('.ingredient-row').length === 1;
        });
    }
    
    updateRemoveButtons();
});
</script>

<?php include('footer.php'); ?>