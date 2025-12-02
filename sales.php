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
$bill_details = null;

// Get products with available stock
$sql_products = "SELECT p.*, 
                COALESCE(SUM(s.current_quantity), 0) as total_stock,
                GROUP_CONCAT(DISTINCT CONCAT(s.batch_no, ':', s.current_quantity, ':', COALESCE(s.avg_price, p.price)) SEPARATOR ';') as batch_info
                FROM products p 
                LEFT JOIN stock s ON p.id = s.product_id AND p.company_id = s.company_id
                WHERE p.company_id = ? AND p.status = 'active' AND p.type = 'finished'
                GROUP BY p.id
                HAVING total_stock > 0
                ORDER BY p.name";
$stmt_products = $conn->prepare($sql_products);
$stmt_products->execute([$company_id]);
$products = $stmt_products->fetchAll();

// Process sale
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(isset($_POST['make_sale'])) {
        try {
            $conn->beginTransaction();

            $customer_name = trim($_POST['customer_name']);
            $customer_phone = trim($_POST['customer_phone']);
            $customer_email = trim($_POST['customer_email']);
            $payment_method = $_POST['payment_method'];
            $products_sold = $_POST['product_id'] ?? [];
            $quantities = $_POST['quantity'] ?? [];
            $prices = $_POST['price'] ?? [];
            $batches = $_POST['batch'] ?? [];

            // Validate
            if(empty($products_sold) || !is_array($products_sold)) {
                throw new Exception("Please add at least one product to the sale.");
            }

            if(empty($customer_name)) {
                $customer_name = "Walk-in Customer";
            }

            // Calculate totals
            $subtotal = 0;
            $tax_rate = 0.05; // 5% tax
            $discount_rate = 0; // You can make this dynamic

            $sale_items = [];
            foreach($products_sold as $index => $product_id) {
                if(!empty($product_id) && !empty($quantities[$index]) && !empty($prices[$index])) {
                    $quantity = floatval($quantities[$index]);
                    $price = floatval($prices[$index]);
                    $batch_no = $batches[$index];
                    $total = $quantity * $price;
                    $subtotal += $total;

                    $sale_items[] = [
                        'product_id' => $product_id,
                        'quantity' => $quantity,
                        'price' => $price,
                        'batch_no' => $batch_no,
                        'total' => $total
                    ];
                }
            }

            if($subtotal <= 0) {
                throw new Exception("Invalid sale amount.");
            }

            $tax = $subtotal * $tax_rate;
            $discount = $subtotal * $discount_rate;
            $total_amount = $subtotal + $tax - $discount;

            // Generate bill number
            $bill_no = 'B' . date('Ymd') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);

            // Create bill
            $sql_bill = "INSERT INTO bill (company_id, user_id, bill_no, client_info, price, tax, discount, total_price, payment_method) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_bill = $conn->prepare($sql_bill);
            
            $client_info = json_encode([
                'name' => $customer_name,
                'phone' => $customer_phone,
                'email' => $customer_email
            ]);

            $stmt_bill->execute([$company_id, $user_id, $bill_no, $client_info, $subtotal, $tax, $discount, $total_amount, $payment_method]);
            $bill_id = $conn->lastInsertId();

            // Process each sold product
            foreach($sale_items as $item) {
                $product_id = $item['product_id'];
                $sold_quantity = $item['quantity'];
                $batch_no = $item['batch_no'];

                // Deduct from stock
                $sql_deduct = "UPDATE stock SET current_quantity = current_quantity - ? 
                              WHERE product_id = ? AND company_id = ? AND batch_no = ? AND current_quantity >= ?";
                $stmt_deduct = $conn->prepare($sql_deduct);
                $stmt_deduct->execute([$sold_quantity, $product_id, $company_id, $batch_no, $sold_quantity]);

                if($stmt_deduct->rowCount() == 0) {
                    throw new Exception("Insufficient stock for product ID: $product_id, batch: $batch_no");
                }

                // Record stock out
                $sql_stock_out = "INSERT INTO stock_out (company_id, bill_id, product_id, batch_no, quantity, price, total_amount) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt_stock_out = $conn->prepare($sql_stock_out);
                $stmt_stock_out->execute([$company_id, $bill_id, $product_id, $batch_no, $sold_quantity, $item['price'], $item['total']]);

                // **AUTO DEDUCT INGREDIENTS FOR FINISHED PRODUCTS**
                $sql_ingredients = "SELECT * FROM ingredient WHERE product_id = ? AND company_id = ?";
                $stmt_ingredients = $conn->prepare($sql_ingredients);
                $stmt_ingredients->execute([$product_id, $company_id]);
                $ingredients = $stmt_ingredients->fetchAll();

                foreach($ingredients as $ingredient) {
                    $required_quantity = $ingredient['quantity_required'] * $sold_quantity;
                    
                    // Get available stock batches for this ingredient (FIFO)
                    $sql_ing_stock = "SELECT * FROM stock 
                                     WHERE product_id = ? AND company_id = ? AND current_quantity > 0 
                                     ORDER BY expiry_date ASC";
                    $stmt_ing_stock = $conn->prepare($sql_ing_stock);
                    $stmt_ing_stock->execute([$ingredient['ingredient_product_id'], $company_id]);
                    $ing_stock_batches = $stmt_ing_stock->fetchAll();
                    
                    $ing_remaining = $required_quantity;
                    
                    foreach($ing_stock_batches as $ing_batch) {
                        if($ing_remaining <= 0) break;
                        
                        $ing_deduct = min($ing_remaining, $ing_batch['current_quantity']);
                        
                        // Update ingredient stock
                        $sql_update_ing_stock = "UPDATE stock SET current_quantity = current_quantity - ? 
                                               WHERE id = ?";
                        $stmt_update_ing_stock = $conn->prepare($sql_update_ing_stock);
                        $stmt_update_ing_stock->execute([$ing_deduct, $ing_batch['id']]);
                        
                        $ing_remaining -= $ing_deduct;
                    }
                    
                    if($ing_remaining > 0) {
                        // Log this issue but don't stop the sale
                        error_log("Insufficient ingredients for product $product_id. Required: $required_quantity, Available: " . ($required_quantity - $ing_remaining));
                    }
                }
            }

            $conn->commit();
            
            // Get bill details for display
            $sql_bill_details = "SELECT b.*, u.name as cashier_name 
                               FROM bill b 
                               LEFT JOIN users u ON b.user_id = u.id 
                               WHERE b.id = ?";
            $stmt_bill_details = $conn->prepare($sql_bill_details);
            $stmt_bill_details->execute([$bill_id]);
            $bill_details = $stmt_bill_details->fetch();

            // Get sale items for display
            $sql_sale_items = "SELECT so.*, p.name as product_name, p.unit 
                              FROM stock_out so 
                              JOIN products p ON so.product_id = p.id 
                              WHERE so.bill_id = ?";
            $stmt_sale_items = $conn->prepare($sql_sale_items);
            $stmt_sale_items->execute([$bill_id]);
            $sale_items_display = $stmt_sale_items->fetchAll();

            $bill_details['items'] = $sale_items_display;
            $success = "Sale completed successfully! Bill #: " . $bill_no;

        } catch(Exception $e) {
            $conn->rollBack();
            $error = "Error processing sale: " . $e->getMessage();
        }
    }
}
?>

<!--begin::App Main-->
<main class="app-main sales-page bg-body-secondary">
    <div class="container-fluid">
        <!--begin::Header-->
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box d-flex justify-content-between align-items-center">
                    <h4 class="page-title">Point of Sale</h4>
                    <div class="btn-group">
                        <a href="bills.php" class="btn btn-info btn-sm">View All Bills</a>
                        <a href="products.php" class="btn btn-success btn-sm">Manage Products</a>
                    </div>
                </div>
            </div>
        </div>
        <!--end::Header-->

        <div class="row">
            <!--begin::Sale Form-->
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Create New Sale</h5>
                    </div>
                    <div class="card-body">
                        <!-- Display messages -->
                        <?php if($error): ?>
                            <div class="alert alert-danger" role="alert">
                                <?php echo htmlspecialchars($error); ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if($success && !$bill_details): ?>
                            <div class="alert alert-success" role="alert">
                                <?php echo htmlspecialchars($success); ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="" id="saleForm">
                            <input type="hidden" name="make_sale" value="1">
                            
                            <!-- Customer Information -->
                            <div class="row g-3 mb-4">
                                <div class="col-12">
                                    <h6 class="border-bottom pb-2">Customer Information</h6>
                                </div>
                                <div class="col-md-4">
                                    <label for="customer_name" class="form-label">Customer Name</label>
                                    <input type="text" class="form-control" id="customer_name" name="customer_name" 
                                           placeholder="Walk-in Customer">
                                </div>
                                <div class="col-md-4">
                                    <label for="customer_phone" class="form-label">Phone</label>
                                    <input type="text" class="form-control" id="customer_phone" name="customer_phone">
                                </div>
                                <div class="col-md-4">
                                    <label for="customer_email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="customer_email" name="customer_email">
                                </div>
                            </div>

                            <!-- Products Section -->
                            <div class="row g-3 mb-4">
                                <div class="col-12">
                                    <h6 class="border-bottom pb-2">Products</h6>
                                </div>
                                
                                <div id="productsContainer">
                                    <div class="product-row row g-2 mb-2">
                                        <div class="col-md-4">
                                            <select class="form-select product-select" name="product_id[]" required onchange="updateProductDetails(this)">
                                                <option value="">Select Product</option>
                                                <?php foreach($products as $product): 
                                                    $batch_info = [];
                                                    if(!empty($product['batch_info'])) {
                                                        $batches = explode(';', $product['batch_info']);
                                                        foreach($batches as $batch) {
                                                            $parts = explode(':', $batch);
                                                            if(count($parts) >= 3) {
                                                                $batch_info[] = [
                                                                    'batch_no' => $parts[0],
                                                                    'quantity' => $parts[1],
                                                                    'price' => $parts[2]
                                                                ];
                                                            }
                                                        }
                                                    }
                                                ?>
                                                    <option value="<?php echo $product['id']; ?>" 
                                                            data-batches='<?php echo json_encode($batch_info); ?>'
                                                            data-price="<?php echo $product['price']; ?>"
                                                            data-stock="<?php echo $product['total_stock']; ?>"
                                                            data-unit="<?php echo htmlspecialchars($product['unit']); ?>">
                                                        <?php echo htmlspecialchars($product['name']); ?> 
                                                        (Stock: <?php echo number_format($product['total_stock'], 2); ?> <?php echo htmlspecialchars($product['unit']); ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <input type="number" class="form-control quantity" name="quantity[]" 
                                                   placeholder="Qty" step="0.01" min="0.01" required onchange="calculateTotal(this)">
                                        </div>
                                        <div class="col-md-2">
                                            <select class="form-select batch-select" name="batch[]" required>
                                                <option value="">Select Batch</option>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <input type="number" class="form-control price" name="price[]" 
                                                   placeholder="Price" step="0.01" min="0" required onchange="calculateTotal(this)">
                                        </div>
                                        <div class="col-md-2">
                                            <input type="text" class="form-control total" placeholder="Total" readonly>
                                        </div>
                                        <div class="col-md-1">
                                            <button type="button" class="btn btn-danger btn-sm remove-product" disabled>×</button>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-12">
                                    <button type="button" class="btn btn-outline-primary btn-sm" id="addProduct">
                                        + Add Another Product
                                    </button>
                                </div>
                            </div>

                            <!-- Payment Information -->
                            <div class="row g-3">
                                <div class="col-12">
                                    <h6 class="border-bottom pb-2">Payment Information</h6>
                                </div>
                                <div class="col-md-6">
                                    <label for="payment_method" class="form-label">Payment Method</label>
                                    <select class="form-select" id="payment_method" name="payment_method" required>
                                        <option value="cash">Cash</option>
                                        <option value="card">Credit/Debit Card</option>
                                        <option value="online">Online Payment</option>
                                        <option value="wallet">Digital Wallet</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <div class="row text-center">
                                                <div class="col-4">
                                                    <small class="text-muted">Subtotal</small>
                                                    <h6 id="subtotalDisplay">$0.00</h6>
                                                </div>
                                                <div class="col-4">
                                                    <small class="text-muted">Tax (5%)</small>
                                                    <h6 id="taxDisplay">$0.00</h6>
                                                </div>
                                                <div class="col-4">
                                                    <small class="text-muted">Total</small>
                                                    <h4 id="totalDisplay">$0.00</h4>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-12">
                                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                        <button type="button" class="btn btn-secondary" onclick="clearForm()">Clear</button>
                                        <button type="submit" class="btn btn-success btn-lg">
                                            <i class="fas fa-receipt"></i> Complete Sale
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <!--end::Sale Form-->
            
            <!--begin::Bill Preview-->
            <div class="col-lg-4">
                <?php if($bill_details): ?>
                    <!-- Bill Receipt -->
                    <div class="card" id="billReceipt">
                        <div class="card-header">
                            <h5 class="card-title">Bill Receipt</h5>
                        </div>
                        <div class="card-body">
                            <div class="text-center mb-3">
                                <h4>INVOICE</h4>
                                <p class="mb-1"><strong>Bill #:</strong> <?php echo htmlspecialchars($bill_details['bill_no']); ?></p>
                                <p class="mb-1"><strong>Date:</strong> <?php echo date('M j, Y g:i A', strtotime($bill_details['bill_date'])); ?></p>
                                <p class="mb-1"><strong>Cashier:</strong> <?php echo htmlspecialchars($bill_details['cashier_name'] ?? 'N/A'); ?></p>
                            </div>
                            
                            <?php 
                            $client_info = json_decode($bill_details['client_info'], true);
                            if($client_info && !empty($client_info['name'])): ?>
                            <div class="mb-3">
                                <strong>Customer:</strong> <?php echo htmlspecialchars($client_info['name']); ?><br>
                                <?php if(!empty($client_info['phone'])): ?>
                                    <strong>Phone:</strong> <?php echo htmlspecialchars($client_info['phone']); ?><br>
                                <?php endif; ?>
                                <?php if(!empty($client_info['email'])): ?>
                                    <strong>Email:</strong> <?php echo htmlspecialchars($client_info['email']); ?>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Qty</th>
                                        <th>Price</th>
                                        <th>Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($bill_details['items'] as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                        <td><?php echo number_format($item['quantity'], 2); ?></td>
                                        <td>$<?php echo number_format($item['price'], 2); ?></td>
                                        <td>$<?php echo number_format($item['total_amount'], 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="3" class="text-end"><strong>Subtotal:</strong></td>
                                        <td><strong>$<?php echo number_format($bill_details['price'], 2); ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end"><strong>Tax (5%):</strong></td>
                                        <td><strong>$<?php echo number_format($bill_details['tax'], 2); ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end"><strong>Total:</strong></td>
                                        <td><strong>$<?php echo number_format($bill_details['total_price'], 2); ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td colspan="3" class="text-end"><strong>Payment Method:</strong></td>
                                        <td><strong><?php echo ucfirst($bill_details['payment_method']); ?></strong></td>
                                    </tr>
                                </tfoot>
                            </table>
                            
                            <div class="text-center mt-3">
                                <p class="text-muted">Thank you for your business!</p>
                                <button class="btn btn-primary btn-sm" onclick="printReceipt()">
                                    <i class="fas fa-print"></i> Print Receipt
                                </button>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Quick Actions -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="card-title">Quick Actions</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <a href="bills.php" class="btn btn-outline-primary">
                                    <i class="fas fa-list"></i> View All Bills
                                </a>
                                <a href="products.php" class="btn btn-outline-success">
                                    <i class="fas fa-boxes"></i> Manage Stock
                                </a>
                                <a href="customers.php" class="btn btn-outline-info">
                                    <i class="fas fa-users"></i> Customer Management
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Today's Summary -->
                    <div class="card mt-4">
                        <div class="card-header">
                            <h6 class="card-title">Today's Summary</h6>
                        </div>
                        <div class="card-body">
                            <?php
                            $today = date('Y-m-d');
                            $sql_today_stats = "SELECT 
                                              COUNT(*) as total_sales,
                                              COALESCE(SUM(total_price), 0) as total_revenue
                                              FROM bill 
                                              WHERE company_id = ? AND DATE(bill_date) = ?";
                            $stmt_today_stats = $conn->prepare($sql_today_stats);
                            $stmt_today_stats->execute([$company_id, $today]);
                            $today_stats = $stmt_today_stats->fetch();
                            ?>
                            <div class="row text-center">
                                <div class="col-6">
                                    <h4 class="text-primary"><?php echo $today_stats['total_sales']; ?></h4>
                                    <small class="text-muted">Today's Sales</small>
                                </div>
                                <div class="col-6">
                                    <h4 class="text-success">$<?php echo number_format($today_stats['total_revenue'], 2); ?></h4>
                                    <small class="text-muted">Today's Revenue</small>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <!--end::Bill Preview-->
        </div>
    </div>
</main>
<!--end::App Main-->

<script>
document.addEventListener('DOMContentLoaded', function() {
    const productsContainer = document.getElementById('productsContainer');
    const addProductBtn = document.getElementById('addProduct');
    
    // Add product row
    addProductBtn.addEventListener('click', function() {
        const newRow = document.createElement('div');
        newRow.className = 'product-row row g-2 mb-2';
        newRow.innerHTML = `
            <div class="col-md-4">
                <select class="form-select product-select" name="product_id[]" required onchange="updateProductDetails(this)">
                    <option value="">Select Product</option>
                    <?php foreach($products as $product): 
                        $batch_info = [];
                        if(!empty($product['batch_info'])) {
                            $batches = explode(';', $product['batch_info']);
                            foreach($batches as $batch) {
                                $parts = explode(':', $batch);
                                if(count($parts) >= 3) {
                                    $batch_info[] = [
                                        'batch_no' => $parts[0],
                                        'quantity' => $parts[1],
                                        'price' => $parts[2]
                                    ];
                                }
                            }
                        }
                    ?>
                        <option value="<?php echo $product['id']; ?>" 
                                data-batches='<?php echo json_encode($batch_info); ?>'
                                data-price="<?php echo $product['price']; ?>"
                                data-stock="<?php echo $product['total_stock']; ?>"
                                data-unit="<?php echo htmlspecialchars($product['unit']); ?>">
                            <?php echo htmlspecialchars($product['name']); ?> 
                            (Stock: <?php echo number_format($product['total_stock'], 2); ?> <?php echo htmlspecialchars($product['unit']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="number" class="form-control quantity" name="quantity[]" 
                       placeholder="Qty" step="0.01" min="0.01" required onchange="calculateTotal(this)">
            </div>
            <div class="col-md-2">
                <select class="form-select batch-select" name="batch[]" required>
                    <option value="">Select Batch</option>
                </select>
            </div>
            <div class="col-md-2">
                <input type="number" class="form-control price" name="price[]" 
                       placeholder="Price" step="0.01" min="0" required onchange="calculateTotal(this)">
            </div>
            <div class="col-md-2">
                <input type="text" class="form-control total" placeholder="Total" readonly>
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-danger btn-sm remove-product">×</button>
            </div>
        `;
        productsContainer.appendChild(newRow);
        updateRemoveButtons();
    });
    
    // Remove product row
    function updateRemoveButtons() {
        const removeButtons = document.querySelectorAll('.remove-product');
        removeButtons.forEach(button => {
            button.addEventListener('click', function() {
                if(document.querySelectorAll('.product-row').length > 1) {
                    this.closest('.product-row').remove();
                    calculateGrandTotal();
                }
            });
            button.disabled = document.querySelectorAll('.product-row').length === 1;
        });
    }
    
    updateRemoveButtons();
});

function updateProductDetails(selectElement) {
    const row = selectElement.closest('.product-row');
    const selectedOption = selectElement.options[selectElement.selectedIndex];
    const batches = JSON.parse(selectedOption.getAttribute('data-batches') || '[]');
    const defaultPrice = selectedOption.getAttribute('data-price');
    const stock = parseFloat(selectedOption.getAttribute('data-stock'));
    
    const batchSelect = row.querySelector('.batch-select');
    const priceInput = row.querySelector('.price');
    const quantityInput = row.querySelector('.quantity');
    
    // Update batch options
    batchSelect.innerHTML = '<option value="">Select Batch</option>';
    batches.forEach(batch => {
        const option = document.createElement('option');
        option.value = batch.batch_no;
        option.textContent = `${batch.batch_no} (${batch.quantity} available - $${batch.price})`;
        option.setAttribute('data-price', batch.price);
        batchSelect.appendChild(option);
    });
    
    // Set default price
    if(defaultPrice && defaultPrice > 0) {
        priceInput.value = defaultPrice;
    }
    
    // Set max quantity based on stock
    quantityInput.max = stock;
    
    // Auto-select first batch if only one available
    if(batches.length === 1) {
        batchSelect.value = batches[0].batch_no;
        priceInput.value = batches[0].price;
    }
    
    calculateTotal(row);
}

function calculateTotal(rowElement) {
    const row = rowElement.closest ? rowElement.closest('.product-row') : rowElement;
    const quantity = parseFloat(row.querySelector('.quantity').value) || 0;
    const price = parseFloat(row.querySelector('.price').value) || 0;
    const total = quantity * price;
    
    row.querySelector('.total').value = total.toFixed(2);
    calculateGrandTotal();
}

function calculateGrandTotal() {
    let subtotal = 0;
    document.querySelectorAll('.product-row').forEach(row => {
        const total = parseFloat(row.querySelector('.total').value) || 0;
        subtotal += total;
    });
    
    const tax = subtotal * 0.05;
    const total = subtotal + tax;
    
    document.getElementById('subtotalDisplay').textContent = '$' + subtotal.toFixed(2);
    document.getElementById('taxDisplay').textContent = '$' + tax.toFixed(2);
    document.getElementById('totalDisplay').textContent = '$' + total.toFixed(2);
}

function clearForm() {
    if(confirm('Are you sure you want to clear the form?')) {
        document.getElementById('saleForm').reset();
        document.querySelectorAll('.product-row').forEach((row, index) => {
            if(index > 0) {
                row.remove();
            }
        });
        calculateGrandTotal();
        updateRemoveButtons();
    }
}

function printReceipt() {
    const receipt = document.getElementById('billReceipt');
    const printWindow = window.open('', '_blank');
    
    printWindow.document.write(`
        <html>
        <head>
            <title>Receipt - ${document.querySelector('.card-title').textContent}</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .text-center { text-align: center; }
                .table { width: 100%; border-collapse: collapse; }
                .table th, .table td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                .table th { background-color: #f8f9fa; }
                .mb-3 { margin-bottom: 1rem; }
                .mt-3 { margin-top: 1rem; }
            </style>
        </head>
        <body>
            ${receipt.innerHTML}
        </body>
        </html>
    `);
    
    printWindow.document.close();
    printWindow.print();
}

// Initialize calculations
calculateGrandTotal();
</script>

<?php include('footer.php'); ?>