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
    header('Location: products_list.php');
    exit();
}

// Initialize variables
$error = '';
$success = '';

// Get product details
$sql_product = "SELECT * FROM products WHERE id = ? AND company_id = ?";
$stmt_product = $conn->prepare($sql_product);
$stmt_product->execute([$product_id, $company_id]);
$product = $stmt_product->fetch();

if(!$product) {
    header('Location: products_list.php');
    exit();
}

// Get product ingredients if it's a finished product
$ingredients = [];
if($product['type'] == 'finished') {
    $sql_ingredients = "SELECT i.*, p.name as ingredient_name, p.unit as ingredient_unit 
                       FROM ingredient i
                       JOIN products p ON i.ingredient_product_id = p.id
                       WHERE i.product_id = ? AND i.company_id = ?";
    $stmt_ingredients = $conn->prepare($sql_ingredients);
    $stmt_ingredients->execute([$product_id, $company_id]);
    $ingredients = $stmt_ingredients->fetchAll();
}

// Get available raw products for ingredients
$sql_raw_products = "SELECT id, name, unit FROM products WHERE company_id = ? AND type = 'raw' AND status = 'active' AND id != ?";
$stmt_raw_products = $conn->prepare($sql_raw_products);
$stmt_raw_products->execute([$company_id, $product_id]);
$raw_products = $stmt_raw_products->fetchAll();

// Handle form submission
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(isset($_POST['update_product'])) {
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        $unit = trim($_POST['unit']);
        $type = $_POST['type'];
        $price = floatval($_POST['price']);
        $status = $_POST['status'];
        
        // Handle image upload
        $image_path = $product['image']; // Keep existing image by default
        
        if(isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $target_dir = "uploads/products/";
            if(!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }
            
            // Validate image file
            $allowed_types = ['jpg', 'jpeg', 'png', 'gif'];
            $image_ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            
            if(in_array($image_ext, $allowed_types)) {
                // Delete old image if exists
                if(!empty($product['image']) && file_exists($product['image'])) {
                    unlink($product['image']);
                }
                
                $image_name = uniqid() . '.' . $image_ext;
                $target_file = $target_dir . $image_name;
                
                if(move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                    $image_path = $target_file;
                } else {
                    $error = "Failed to upload image.";
                }
            } else {
                $error = "Only JPG, JPEG, PNG & GIF files are allowed.";
            }
        }

        // Validate inputs
        if(empty($name)) {
            $error = "Product name is required.";
        } elseif($price < 0) {
            $error = "Price cannot be negative.";
        } else {
            try {
                // Check if product name already exists (excluding current product)
                $sql_check = "SELECT id FROM products WHERE name = ? AND company_id = ? AND id != ?";
                $stmt_check = $conn->prepare($sql_check);
                $stmt_check->execute([$name, $company_id, $product_id]);
                
                if($stmt_check->rowCount() > 0) {
                    $error = "A product with this name already exists.";
                } else {
                    // Update product
                    $sql_update = "UPDATE products SET name = ?, description = ?, image = ?, unit = ?, type = ?, price = ?, status = ?, updated_at = CURRENT_TIMESTAMP 
                                  WHERE id = ? AND company_id = ?";
                    $stmt_update = $conn->prepare($sql_update);
                    
                    if($stmt_update->execute([$name, $description, $image_path, $unit, $type, $price, $status, $product_id, $company_id])) {
                        $success = "Product updated successfully.";
                        
                        // Handle ingredients if this is a finished product
                        if($type == 'finished' && isset($_POST['ingredient_product_id'])) {
                            // Delete existing ingredients
                            $sql_delete_ingredients = "DELETE FROM ingredient WHERE product_id = ? AND company_id = ?";
                            $stmt_delete_ingredients = $conn->prepare($sql_delete_ingredients);
                            $stmt_delete_ingredients->execute([$product_id, $company_id]);
                            
                            // Insert new ingredients
                            $ingredient_ids = $_POST['ingredient_product_id'];
                            $quantities = $_POST['ingredient_quantity'];
                            $units = $_POST['ingredient_unit'];
                            
                            $ingredients_added = false;
                            foreach($ingredient_ids as $index => $ingredient_id) {
                                if(!empty($ingredient_id) && !empty($quantities[$index]) && $quantities[$index] > 0) {
                                    $sql_ing = "INSERT INTO ingredient (company_id, product_id, ingredient_product_id, quantity_required, unit) 
                                               VALUES (?, ?, ?, ?, ?)";
                                    $stmt_ing = $conn->prepare($sql_ing);
                                    $stmt_ing->execute([$company_id, $product_id, $ingredient_id, $quantities[$index], $units[$index]]);
                                    $ingredients_added = true;
                                }
                            }
                            if($ingredients_added) {
                                $success .= " Recipe updated successfully.";
                            }
                        } elseif($type != 'finished') {
                            // Remove ingredients if product type changed from finished
                            $sql_delete_ingredients = "DELETE FROM ingredient WHERE product_id = ? AND company_id = ?";
                            $stmt_delete_ingredients = $conn->prepare($sql_delete_ingredients);
                            $stmt_delete_ingredients->execute([$product_id, $company_id]);
                        }
                        
                        // Refresh product data
                        $stmt_product->execute([$product_id, $company_id]);
                        $product = $stmt_product->fetch();
                        
                        // Refresh ingredients if needed
                        if($product['type'] == 'finished') {
                            $stmt_ingredients->execute([$product_id, $company_id]);
                            $ingredients = $stmt_ingredients->fetchAll();
                        } else {
                            $ingredients = [];
                        }
                        
                    } else {
                        $error = "Error updating product.";
                    }
                }
            } catch(PDOException $e) {
                $error = "Database error: " . $e->getMessage();
            }
        }
    }
    
    // Handle product deletion
    if(isset($_POST['delete_product'])) {
        try {
            // Soft delete - set status to inactive
            $sql_delete = "UPDATE products SET status = 'inactive', updated_at = CURRENT_TIMESTAMP 
                          WHERE id = ? AND company_id = ?";
            $stmt_delete = $conn->prepare($sql_delete);
            
            if($stmt_delete->execute([$product_id, $company_id])) {
                $success = "Product deleted successfully.";
                // Redirect after 2 seconds
                echo '<script>setTimeout(function() { window.location.href = "products_list.php"; }, 2000);</script>';
            } else {
                $error = "Error deleting product.";
            }
        } catch(PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>

<!--begin::App Main-->
<main class="app-main edit-product-page bg-body-secondary">
    <div class="container-fluid">
        <!--begin::Header-->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">Edit Product</h4>
                    <div class="btn-group">
                        <a href="products_list.php" class="btn btn-secondary btn-sm">Back to Products</a>
                        <a href="product_details.php?id=<?php echo $product_id; ?>" class="btn btn-info btn-sm">View Details</a>
                    </div>
                </div>
            </div>
        </div>
        <!--end::Header-->

        <div class="row">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Edit Product Information</h5>
                    </div>
                    <div class="card-body">
                        <!-- Display messages -->
                        <?php if($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($error); ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="" enctype="multipart/form-data" id="editProductForm" novalidate>
                            <input type="hidden" name="update_product" value="1">
                            
                            <div class="row g-3">
                                <!-- Product Image -->
                                <div class="col-12">
                                    <label for="image" class="form-label">Product Image</label>
                                    <div class="mb-3">
                                        <?php if($product['image']): ?>
                                            <img src="<?php echo htmlspecialchars($product['image']); ?>" 
                                                 alt="Current product image" 
                                                 class="img-thumbnail mb-2" 
                                                 style="max-height: 200px;">
                                            <br>
                                            <small class="text-muted">Current image</small>
                                        <?php else: ?>
                                            <div class="bg-light rounded d-flex align-items-center justify-content-center mb-2" 
                                                 style="height: 150px;">
                                                <i class="fas fa-box fa-2x text-muted"></i>
                                            </div>
                                            <small class="text-muted">No image uploaded</small>
                                        <?php endif; ?>
                                    </div>
                                    <input type="file" class="form-control" id="image" name="image" accept="image/*">
                                    <small class="form-text text-muted">Upload JPG, PNG, or GIF image (max 2MB)</small>
                                </div>
                                
                                <!-- Product Name -->
                                <div class="col-md-6">
                                    <label for="name" class="form-label">Product Name *</label>
                                    <input type="text" class="form-control" id="name" name="name" 
                                           value="<?php echo htmlspecialchars($product['name']); ?>" 
                                           required>
                                    <div class="invalid-feedback">Please provide a product name.</div>
                                </div>
                                
                                <!-- Product Type -->
                                <div class="col-md-6">
                                    <label for="type" class="form-label">Product Type *</label>
                                    <select class="form-select" id="type" name="type" required onchange="toggleIngredientsSection()">
                                        <option value="raw" <?php echo $product['type'] == 'raw' ? 'selected' : ''; ?>>Raw Material</option>
                                        <option value="finished" <?php echo $product['type'] == 'finished' ? 'selected' : ''; ?>>Finished Product</option>
                                        <option value="semi_finished" <?php echo $product['type'] == 'semi_finished' ? 'selected' : ''; ?>>Semi-Finished</option>
                                    </select>
                                    <div class="invalid-feedback">Please select a product type.</div>
                                </div>
                                
                                <!-- Description -->
                                <div class="col-12">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($product['description']); ?></textarea>
                                </div>
                                
                                <!-- Unit -->
                                <div class="col-md-6">
                                    <label for="unit" class="form-label">Unit</label>
                                    <select class="form-select" id="unit" name="unit">
                                        <option value="">Select Unit</option>
                                        <option value="kg" <?php echo $product['unit'] == 'kg' ? 'selected' : ''; ?>>Kilogram (kg)</option>
                                        <option value="g" <?php echo $product['unit'] == 'g' ? 'selected' : ''; ?>>Gram (g)</option>
                                        <option value="piece" <?php echo $product['unit'] == 'piece' ? 'selected' : ''; ?>>Piece</option>
                                        <option value="pack" <?php echo $product['unit'] == 'pack' ? 'selected' : ''; ?>>Pack</option>
                                        <option value="liter" <?php echo $product['unit'] == 'liter' ? 'selected' : ''; ?>>Liter</option>
                                        <option value="ml" <?php echo $product['unit'] == 'ml' ? 'selected' : ''; ?>>Milliliter (ml)</option>
                                        <option value="box" <?php echo $product['unit'] == 'box' ? 'selected' : ''; ?>>Box</option>
                                        <option value="carton" <?php echo $product['unit'] == 'carton' ? 'selected' : ''; ?>>Carton</option>
                                    </select>
                                </div>
                                
                                <!-- Price -->
                                <div class="col-md-6">
                                    <label for="price" class="form-label">Price ($)</label>
                                    <input type="number" class="form-control" id="price" name="price" 
                                           value="<?php echo number_format($product['price'], 2); ?>" 
                                           step="0.01" min="0" required>
                                    <div class="invalid-feedback">Please provide a valid price.</div>
                                </div>
                                
                                <!-- Status -->
                                <div class="col-md-6">
                                    <label for="status" class="form-label">Status</label>
                                    <select class="form-select" id="status" name="status">
                                        <option value="active" <?php echo $product['status'] == 'active' ? 'selected' : ''; ?>>Active</option>
                                        <option value="inactive" <?php echo $product['status'] == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    </select>
                                </div>
                                
                                <!-- Ingredients Section -->
                                <div class="col-12" id="ingredientsSection" style="display: <?php echo $product['type'] == 'finished' ? 'block' : 'none'; ?>;">
                                    <div class="border p-3 rounded">
                                        <h6 class="mb-3">Product Recipe (Ingredients Required)</h6>
                                        <small class="text-muted d-block mb-2">Select raw materials needed to make this product</small>
                                        <div id="ingredientsContainer">
                                            <?php if(!empty($ingredients)): ?>
                                                <?php foreach($ingredients as $index => $ingredient): ?>
                                                <div class="ingredient-row row g-2 mb-2">
                                                    <div class="col-md-5">
                                                        <select class="form-select ingredient-product" name="ingredient_product_id[]" required>
                                                            <option value="">Select Raw Material</option>
                                                            <?php foreach($raw_products as $raw_prod): ?>
                                                                <option value="<?php echo $raw_prod['id']; ?>" 
                                                                    <?php echo $ingredient['ingredient_product_id'] == $raw_prod['id'] ? 'selected' : ''; ?>>
                                                                    <?php echo htmlspecialchars($raw_prod['name']); ?> (<?php echo htmlspecialchars($raw_prod['unit']); ?>)
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <div class="invalid-feedback">Please select an ingredient.</div>
                                                    </div>
                                                    <div class="col-md-3">
                                                        <input type="number" class="form-control" name="ingredient_quantity[]" 
                                                               value="<?php echo number_format($ingredient['quantity_required'], 2); ?>" 
                                                               placeholder="Quantity" step="0.01" min="0.01" required>
                                                        <div class="invalid-feedback">Please provide a valid quantity.</div>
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
                                                        <select class="form-select ingredient-product" name="ingredient_product_id[]" required>
                                                            <option value="">Select Raw Material</option>
                                                            <?php foreach($raw_products as $raw_prod): ?>
                                                                <option value="<?php echo $raw_prod['id']; ?>">
                                                                    <?php echo htmlspecialchars($raw_prod['name']); ?> (<?php echo htmlspecialchars($raw_prod['unit']); ?>)
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <div class="invalid-feedback">Please select an ingredient.</div>
                                                    </div>
                                                    <div class="col-md-3">
                                                        <input type="number" class="form-control" name="ingredient_quantity[]" placeholder="Quantity" step="0.01" min="0.01" required>
                                                        <div class="invalid-feedback">Please provide a valid quantity.</div>
                                                    </div>
                                                    <div class="col-md-3">
                                                        <input type="text" class="form-control" name="ingredient_unit[]" placeholder="Unit">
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
                                    </div>
                                </div>
                                
                                <!-- Form Actions -->
                                <div class="col-12">
                                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i> Update Product
                                        </button>
                                        <a href="products_list.php" class="btn btn-secondary">Cancel</a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- Right Column - Product Info & Actions -->
            <div class="col-lg-4">
                <!-- Product Summary -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h6 class="card-title">Product Summary</h6>
                    </div>
                    <div class="card-body">
                        <div class="text-center mb-3">
                            <?php if($product['image']): ?>
                                <img src="<?php echo htmlspecialchars($product['image']); ?>" 
                                     alt="<?php echo htmlspecialchars($product['name']); ?>" 
                                     class="img-fluid rounded" style="max-height: 150px;">
                            <?php else: ?>
                                <div class="bg-light rounded d-flex align-items-center justify-content-center" 
                                     style="height: 150px;">
                                    <i class="fas fa-box fa-2x text-muted"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <table class="table table-sm table-borderless">
                            <tr>
                                <td><strong>ID:</strong></td>
                                <td>#<?php echo $product['id']; ?></td>
                            </tr>
                            <tr>
                                <td><strong>Created:</strong></td>
                                <td><?php echo date('M j, Y', strtotime($product['created_at'])); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Updated:</strong></td>
                                <td><?php echo date('M j, Y', strtotime($product['updated_at'])); ?></td>
                            </tr>
                            <tr>
                                <td><strong>Status:</strong></td>
                                <td>
                                    <span class="badge bg-<?php echo $product['status'] == 'active' ? 'success' : 'danger'; ?>">
                                        <?php echo ucfirst($product['status']); ?>
                                    </span>
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h6 class="card-title">Quick Actions</h6>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="product_details.php?id=<?php echo $product_id; ?>" class="btn btn-outline-info">
                                <i class="fas fa-eye"></i> View Details
                            </a>
                            <a href="stock_in.php?product_id=<?php echo $product_id; ?>" class="btn btn-outline-success">
                                <i class="fas fa-plus"></i> Add Stock
                            </a>
                            <?php if($product['type'] == 'finished'): ?>
                                <a href="product_ingredients.php?id=<?php echo $product_id; ?>" class="btn btn-outline-warning">
                                    <i class="fas fa-list"></i> Manage Recipe
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Danger Zone -->
                <div class="card border-danger">
                    <div class="card-header bg-danger text-white">
                        <h6 class="card-title mb-0">Danger Zone</h6>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small mb-3">
                            Once you delete a product, there is no going back. Please be certain.
                        </p>
                        <form method="POST" action="" onsubmit="return confirmDelete()">
                            <input type="hidden" name="delete_product" value="1">
                            <button type="submit" class="btn btn-danger w-100">
                                <i class="fas fa-trash"></i> Delete This Product
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
<!--end::App Main-->

<script>
function toggleIngredientsSection() {
    const type = document.getElementById('type').value;
    const ingredientsSection = document.getElementById('ingredientsSection');
    
    if(type === 'finished') {
        ingredientsSection.style.display = 'block';
        // Make all ingredient fields required
        document.querySelectorAll('.ingredient-product, [name="ingredient_quantity[]"]').forEach(field => {
            field.required = true;
        });
    } else {
        ingredientsSection.style.display = 'none';
        // Remove required from ingredient fields
        document.querySelectorAll('.ingredient-product, [name="ingredient_quantity[]"]').forEach(field => {
            field.required = false;
        });
    }
}

function confirmDelete() {
    return confirm('Are you sure you want to delete this product? This action cannot be undone and will remove all associated data including stock and sales history.');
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
                <select class="form-select ingredient-product" name="ingredient_product_id[]" required>
                    <option value="">Select Raw Material</option>
                    <?php foreach($raw_products as $raw_prod): ?>
                        <option value="<?php echo $raw_prod['id']; ?>">
                            <?php echo htmlspecialchars($raw_prod['name']); ?> (<?php echo htmlspecialchars($raw_prod['unit']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback">Please select an ingredient.</div>
            </div>
            <div class="col-md-3">
                <input type="number" class="form-control" name="ingredient_quantity[]" placeholder="Quantity" step="0.01" min="0.01" required>
                <div class="invalid-feedback">Please provide a valid quantity.</div>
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
                    updateRemoveButtons();
                }
            });
            // Enable/disable remove buttons based on count
            const ingredientRows = document.querySelectorAll('.ingredient-row');
            removeButtons.forEach(btn => {
                btn.disabled = ingredientRows.length === 1;
            });
        });
    }
    
    // Form validation
    const form = document.getElementById('editProductForm');
    form.addEventListener('submit', function(event) {
        if (!form.checkValidity()) {
            event.preventDefault();
            event.stopPropagation();
        }
        form.classList.add('was-validated');
    });
    
    // Initialize remove buttons
    updateRemoveButtons();
    
    // Handle hidden required fields issue
    const typeSelect = document.getElementById('type');
    typeSelect.addEventListener('change', function() {
        // This will trigger the toggleIngredientsSection function
        // which handles the required attribute for hidden fields
    });
});
</script>

<?php include('footer.php'); ?>