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

// Get product ID from URL
$product_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if($product_id == 0) {
    header('Location: products.php');
    exit();
}

// Get product details
$sql_product = "SELECT * FROM products WHERE id = ? AND company_id = ?";
$stmt_product = $conn->prepare($sql_product);
$stmt_product->execute([$product_id, $company_id]);
$product = $stmt_product->fetch();

if(!$product) {
    header('Location: products.php');
    exit();
}

// Initialize variables
$error = '';
$success = '';

// Get existing ingredients for this product
$sql_ingredients = "SELECT i.*, p.name as ingredient_name, p.unit as ingredient_unit 
                   FROM ingredient i 
                   JOIN products p ON i.ingredient_product_id = p.id 
                   WHERE i.product_id = ? AND i.company_id = ? AND i.status = 'active'";
$stmt_ingredients = $conn->prepare($sql_ingredients);
$stmt_ingredients->execute([$product_id, $company_id]);
$existing_ingredients = $stmt_ingredients->fetchAll();

// Get available products for ingredients
$sql_available_products = "SELECT id, name, unit FROM products WHERE company_id = ? AND status = 'active' AND id != ?";
$stmt_available_products = $conn->prepare($sql_available_products);
$stmt_available_products->execute([$company_id, $product_id]);
$available_products = $stmt_available_products->fetchAll();

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(isset($_POST['add_ingredients'])) {
        try {
            $ingredient_ids = $_POST['ingredient_product_id'] ?? [];
            $quantities = $_POST['ingredient_quantity'] ?? [];
            $units = $_POST['ingredient_unit'] ?? [];
            
            // Delete existing ingredients
            $sql_delete = "DELETE FROM ingredient WHERE product_id = ? AND company_id = ?";
            $stmt_delete = $conn->prepare($sql_delete);
            $stmt_delete->execute([$product_id, $company_id]);
            
            // Insert new ingredients
            foreach($ingredient_ids as $index => $ingredient_id) {
                if(!empty($ingredient_id) && !empty($quantities[$index])) {
                    $sql_insert = "INSERT INTO ingredient (company_id, product_id, ingredient_product_id, quantity_required, unit) 
                                  VALUES (?, ?, ?, ?, ?)";
                    $stmt_insert = $conn->prepare($sql_insert);
                    $stmt_insert->execute([$company_id, $product_id, $ingredient_id, $quantities[$index], $units[$index]]);
                }
            }
            
            $success = "Ingredients updated successfully!";
            
        } catch(PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>

<!--begin::App Main-->
<main class="app-main ingredients-page bg-body-secondary">
    <div class="container-fluid">
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">Product Ingredients - <?php echo htmlspecialchars($product['name']); ?></h4>
                    <a href="products.php" class="btn btn-secondary btn-sm">Back to Products</a>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Manage Ingredients</h5>
                    </div>
                    <div class="card-body">
                        <?php if($error): ?>
                            <div class="alert alert-danger" role="alert">
                                <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($success): ?>
                            <div class="alert alert-success" role="alert">
                                <?php echo htmlspecialchars($success); ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="">
                            <input type="hidden" name="add_ingredients" value="1">
                            
                            <div id="ingredientsContainer">
                                <?php if(count($existing_ingredients) > 0): ?>
                                    <?php foreach($existing_ingredients as $index => $ingredient): ?>
                                    <div class="ingredient-row row g-2 mb-2">
                                        <div class="col-md-5">
                                            <select class="form-select" name="ingredient_product_id[]" required>
                                                <option value="">Select Ingredient</option>
                                                <?php foreach($available_products as $avail_prod): ?>
                                                    <option value="<?php echo $avail_prod['id']; ?>" 
                                                        <?php echo ($ingredient['ingredient_product_id'] == $avail_prod['id']) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars($avail_prod['name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="number" class="form-control" name="ingredient_quantity[]" 
                                                   value="<?php echo $ingredient['quantity_required']; ?>" 
                                                   placeholder="Quantity" step="0.01" min="0" required>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="text" class="form-control" name="ingredient_unit[]" 
                                                   value="<?php echo htmlspecialchars($ingredient['unit']); ?>" 
                                                   placeholder="Unit">
                                        </div>
                                        <div class="col-md-1">
                                            <button type="button" class="btn btn-danger btn-sm remove-ingredient">×</button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="ingredient-row row g-2 mb-2">
                                        <div class="col-md-5">
                                            <select class="form-select" name="ingredient_product_id[]" required>
                                                <option value="">Select Ingredient</option>
                                                <?php foreach($available_products as $avail_prod): ?>
                                                    <option value="<?php echo $avail_prod['id']; ?>">
                                                        <?php echo htmlspecialchars($avail_prod['name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="number" class="form-control" name="ingredient_quantity[]" 
                                                   placeholder="Quantity" step="0.01" min="0" required>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="text" class="form-control" name="ingredient_unit[]" 
                                                   placeholder="Unit">
                                        </div>
                                        <div class="col-md-1">
                                            <button type="button" class="btn btn-danger btn-sm remove-ingredient" disabled>×</button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <button type="button" class="btn btn-outline-primary btn-sm mt-2" id="addIngredient">
                                + Add More Ingredients
                            </button>
                            
                            <div class="mt-4">
                                <button type="submit" class="btn btn-success">Save Ingredients</button>
                                <a href="products.php" class="btn btn-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Product Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="product-info">
                            <?php if($product['image']): ?>
                                <img src="<?php echo htmlspecialchars($product['image']); ?>" 
                                     alt="<?php echo htmlspecialchars($product['name']); ?>" 
                                     class="img-fluid rounded mb-3">
                            <?php endif; ?>
                            
                            <h6><?php echo htmlspecialchars($product['name']); ?></h6>
                            <p class="text-muted"><?php echo htmlspecialchars($product['description']); ?></p>
                            
                            <div class="product-details">
                                <p><strong>Type:</strong> 
                                    <span class="badge bg-<?php 
                                        echo $product['type'] == 'raw' ? 'warning' : 
                                             ($product['type'] == 'finished' ? 'success' : 'primary'); 
                                    ?>">
                                        <?php echo ucfirst(str_replace('_', ' ', $product['type'])); ?>
                                    </span>
                                </p>
                                <p><strong>Unit:</strong> <?php echo htmlspecialchars($product['unit']); ?></p>
                                <p><strong>Price:</strong> $<?php echo number_format($product['price'], 2); ?></p>
                                <p><strong>Ingredient Based:</strong> 
                                    <span class="badge bg-<?php echo $product['ingredient'] == '1' ? 'info' : 'secondary'; ?>">
                                        <?php echo $product['ingredient'] == '1' ? 'Yes' : 'No'; ?>
                                    </span>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<!--end::App Main-->

<script>
document.addEventListener('DOMContentLoaded', function() {
    const ingredientsContainer = document.getElementById('ingredientsContainer');
    const addIngredientBtn = document.getElementById('addIngredient');
    
    // Add ingredient row
    addIngredientBtn.addEventListener('click', function() {
        const newRow = document.createElement('div');
        newRow.className = 'ingredient-row row g-2 mb-2';
        newRow.innerHTML = `
            <div class="col-md-5">
                <select class="form-select" name="ingredient_product_id[]" required>
                    <option value="">Select Ingredient</option>
                    <?php foreach($available_products as $avail_prod): ?>
                        <option value="<?php echo $avail_prod['id']; ?>">
                            <?php echo htmlspecialchars($avail_prod['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <input type="number" class="form-control" name="ingredient_quantity[]" placeholder="Quantity" step="0.01" min="0" required>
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