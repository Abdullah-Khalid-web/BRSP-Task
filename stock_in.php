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
$stock_items = [];
$total_amount = 0;

// Get vendors
$sql_vendors = "SELECT id, name FROM vendors WHERE company_id = ? AND status = 'active'";
$stmt_vendors = $conn->prepare($sql_vendors);
$stmt_vendors->execute([$company_id]);
$vendors = $stmt_vendors->fetchAll();

// Get products
$sql_products = "SELECT id, name, unit, price FROM products WHERE company_id = ? AND status = 'active'";
$stmt_products = $conn->prepare($sql_products);
$stmt_products->execute([$company_id]);
$products = $stmt_products->fetchAll();

if($_SERVER['REQUEST_METHOD'] == 'POST') {
    if(isset($_POST['add_stock'])) {
        try {
            $conn->beginTransaction();
            
            $vendor_id = intval($_POST['vendor_id']);
            $stock_in_date = $_POST['stock_in_date'];
            $batch_no = trim($_POST['batch_no']);
            $products_data = $_POST['product_id'];
            $quantities = $_POST['quantity'];
            $buying_prices = $_POST['buying_price'];
            $selling_prices = $_POST['price'];
            $expiry_dates = $_POST['expiry_date'];
            $barcodes = $_POST['barcode'];
            
            // Validate
            if(empty($vendor_id) || empty($stock_in_date) || empty($batch_no)) {
                throw new Exception("Vendor, date and batch number are required.");
            }
            
            if(empty($products_data) || !is_array($products_data)) {
                throw new Exception("Please add at least one product.");
            }
            
            // Check if batch number already exists (immutable tracking)
            $sql_check_batch = "SELECT id FROM stock_in WHERE company_id = ? AND batch_no = ?";
            $stmt_check_batch = $conn->prepare($sql_check_batch);
            $stmt_check_batch->execute([$company_id, $batch_no]);
            if($stmt_check_batch->rowCount() > 0) {
                throw new Exception("Batch number already exists. Please use a unique batch number.");
            }
            
            // Calculate total amount for vendor payment
            $total_bill_amount = 0;
            $product_details = [];
            
            // Process each product
            foreach($products_data as $index => $product_id) {
                if(!empty($product_id) && !empty($quantities[$index]) && !empty($buying_prices[$index])) {
                    $quantity = floatval($quantities[$index]);
                    $buying_price = floatval($buying_prices[$index]);
                    $selling_price = !empty($selling_prices[$index]) ? floatval($selling_prices[$index]) : $buying_price;
                    $expiry_date = !empty($expiry_dates[$index]) ? $expiry_dates[$index] : null;
                    $barcode = !empty($barcodes[$index]) ? $barcodes[$index] : null;
                    
                    // Calculate product total
                    $product_total = $quantity * $buying_price;
                    $total_bill_amount += $product_total;
                    
                    // Store product details for description
                    $product_details[] = [
                        'product_id' => $product_id,
                        'quantity' => $quantity,
                        'buying_price' => $buying_price,
                        'total' => $product_total
                    ];
                    
                    // Insert into stock_in (immutable record)
                    $sql_stock_in = "INSERT INTO stock_in (company_id, product_id, quantity, buying_price, price, expiry_date, batch_no, vendor_id, barcode, stock_in_date, total_amount, payment_status) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')";
                    $stmt_stock_in = $conn->prepare($sql_stock_in);
                    $stmt_stock_in->execute([
                        $company_id, 
                        $product_id, 
                        $quantity, 
                        $buying_price, 
                        $selling_price, 
                        $expiry_date, 
                        $batch_no, 
                        $vendor_id, 
                        $barcode, 
                        $stock_in_date,
                        $product_total
                    ]);
                    
                    $stock_in_id = $conn->lastInsertId();
                    
                    // Update or insert into stock table
                    $sql_check_stock = "SELECT id, current_quantity FROM stock WHERE company_id = ? AND product_id = ? AND batch_no = ?";
                    $stmt_check_stock = $conn->prepare($sql_check_stock);
                    $stmt_check_stock->execute([$company_id, $product_id, $batch_no]);
                    
                    if($stmt_check_stock->rowCount() > 0) {
                        $stock = $stmt_check_stock->fetch();
                        $new_quantity = $stock['current_quantity'] + $quantity;
                        
                        $sql_update_stock = "UPDATE stock SET current_quantity = ?, last_updated = CURRENT_TIMESTAMP 
                                            WHERE id = ?";
                        $stmt_update_stock = $conn->prepare($sql_update_stock);
                        $stmt_update_stock->execute([$new_quantity, $stock['id']]);
                    } else {
                        $sql_insert_stock = "INSERT INTO stock (company_id, product_id, current_quantity, batch_no, expiry_date, avg_price) 
                                            VALUES (?, ?, ?, ?, ?, ?)";
                        $stmt_insert_stock = $conn->prepare($sql_insert_stock);
                        $stmt_insert_stock->execute([$company_id, $product_id, $quantity, $batch_no, $expiry_date, $buying_price]);
                    }
                }
            }
            
            // Create vendor payment record with pending status for the total bill
            if($total_bill_amount > 0) {
                // Build description with product details
                $description = "Stock purchase - Batch: " . $batch_no . "\n";
                foreach($product_details as $product) {
                    $sql_product_name = "SELECT name FROM products WHERE id = ?";
                    $stmt_product_name = $conn->prepare($sql_product_name);
                    $stmt_product_name->execute([$product['product_id']]);
                    $product_name = $stmt_product_name->fetchColumn();
                    
                    $description .= $product_name . ": " . $product['quantity'] . " × $" . $product['buying_price'] . " = $" . $product['total'] . "\n";
                }
                
                $sql_vendor_payment = "INSERT INTO vendor_payments (company_id, vendor_id, stock_in_id, payment_date, payment_amount, payment_method, status, description) 
                                      VALUES (?, ?, ?, ?, ?, 'cash', 'pending', ?)";
                $stmt_vendor_payment = $conn->prepare($sql_vendor_payment);
                $stmt_vendor_payment->execute([
                    $company_id,
                    $vendor_id,
                    $stock_in_id,
                    $stock_in_date,
                    $total_bill_amount,
                    $description
                ]);
                
                // Update stock_in with total amount
                $sql_update_total = "UPDATE stock_in SET total_amount = ? WHERE batch_no = ? AND company_id = ?";
                $stmt_update_total = $conn->prepare($sql_update_total);
                $stmt_update_total->execute([$total_bill_amount, $batch_no, $company_id]);
            }
            
            $conn->commit();
            $success = "Stock added successfully! Batch: " . htmlspecialchars($batch_no) . 
                      ". Total Bill: $" . number_format($total_bill_amount, 2) . 
                      " (Payment Status: Pending)";
            
            // Clear form but keep vendor selection for quick additions
            $selected_vendor = $vendor_id;
            $_POST = [];
            $_POST['vendor_id'] = $selected_vendor;
            
        } catch(Exception $e) {
            $conn->rollBack();
            $error = "Error: " . $e->getMessage();
        }
    }
}
?>


<!--begin::App Main-->
<main class="app-main stock-in-page bg-body-secondary">
    <div class="container-fluid">
        <div class="row mb-4">
            <div class="col-12">
                <div class="page-title-box">
                    <h4 class="page-title">Stock In Management</h4>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Add Stock</h5>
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

                        <form method="POST" action="" id="stockInForm">
                            <input type="hidden" name="add_stock" value="1">
                            
                            <div class="row g-3 mb-4">
                                <div class="col-md-4">
                                    <label for="vendor_id" class="form-label">Vendor *</label>
                                    <select class="form-select" id="vendor_id" name="vendor_id" required>
                                        <option value="">Select Vendor</option>
                                        <?php foreach($vendors as $vendor): ?>
                                            <option value="<?php echo $vendor['id']; ?>" <?php echo (isset($_POST['vendor_id']) && $_POST['vendor_id'] == $vendor['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($vendor['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="stock_in_date" class="form-label">Stock In Date *</label>
                                    <input type="date" class="form-control" id="stock_in_date" name="stock_in_date" 
                                           value="<?php echo isset($_POST['stock_in_date']) ? $_POST['stock_in_date'] : date('Y-m-d'); ?>" 
                                           required>
                                </div>
                                
                                <div class="col-md-4">
                                    <label for="batch_no" class="form-label">Batch Number *</label>
                                    <input type="text" class="form-control" id="batch_no" name="batch_no" 
                                           value="<?php echo isset($_POST['batch_no']) ? htmlspecialchars($_POST['batch_no']) : 'BATCH-' . date('Ymd-His'); ?>" 
                                           required>
                                </div>
                            </div>
                            
                            <h6 class="mb-3">Products</h6>
                            <div id="productsContainer">
                                <div class="product-row row g-2 mb-2">
                                    <div class="col-md-2">
                                        <select class="form-select product-select" name="product_id[]" required>
                                            <option value="">Select Product</option>
                                            <?php foreach($products as $product): ?>
                                                <option value="<?php echo $product['id']; ?>" data-unit="<?php echo htmlspecialchars($product['unit']); ?>" data-price="<?php echo $product['price']; ?>">
                                                    <?php echo htmlspecialchars($product['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <input type="number" class="form-control quantity" name="quantity[]" placeholder="Qty" step="0.01" min="0" required>
                                    </div>
                                    <div class="col-md-2">
                                        <input type="number" class="form-control buying-price" name="buying_price[]" placeholder="Buying Price" step="0.01" min="0" required>
                                    </div>
                                    <div class="col-md-2">
                                        <input type="number" class="form-control price" name="price[]" placeholder="Selling Price" step="0.01" min="0">
                                    </div>
                                    <div class="col-md-2">
                                        <input type="date" class="form-control" name="expiry_date[]" placeholder="Expiry">
                                    </div>
                                    <div class="col-md-1">
                                        <input type="text" class="form-control" name="barcode[]" placeholder="Barcode">
                                    </div>
                                    <div class="col-md-1">
                                        <button type="button" class="btn btn-danger btn-sm remove-product" disabled>×</button>
                                    </div>
                                </div>
                            </div>
                            
                            <button type="button" class="btn btn-outline-primary btn-sm mt-2" id="addProduct">
                                + Add Another Product
                            </button>
                            
                            <div class="mt-4 border-top pt-3">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6>Total Bill Amount: $<span id="totalBillAmount">0.00</span></h6>
                                        <small class="text-muted">This amount will be added as pending payment to the vendor.</small>
                                    </div>
                                    <div class="col-md-6 text-end">
                                        <button type="submit" class="btn btn-success">Save Stock In</button>
                                        <button type="button" class="btn btn-info" onclick="printStockIn()">Print Details</button>
                                        <button type="reset" class="btn btn-secondary">Reset</button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title">Stock Summary</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>Batch</th>
                                        <th>Stock</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $sql_stock_summary = "SELECT p.name, s.batch_no, s.current_quantity, p.unit 
                                                         FROM stock s 
                                                         JOIN products p ON s.product_id = p.id 
                                                         WHERE s.company_id = ? AND s.current_quantity > 0 
                                                         ORDER BY p.name, s.batch_no";
                                    $stmt_stock_summary = $conn->prepare($sql_stock_summary);
                                    $stmt_stock_summary->execute([$company_id]);
                                    $stock_summary = $stmt_stock_summary->fetchAll();
                                    
                                    foreach($stock_summary as $stock):
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($stock['name']); ?></td>
                                        <td><small class="text-muted"><?php echo htmlspecialchars($stock['batch_no']); ?></small></td>
                                        <td>
                                            <span class="badge bg-success">
                                                <?php echo number_format($stock['current_quantity'], 2); ?> <?php echo htmlspecialchars($stock['unit']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-header">
                        <h5 class="card-title">Pending Vendor Payments</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Vendor</th>
                                        <th>Amount</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $sql_pending_payments = "SELECT vp.payment_amount, vp.payment_date, v.name 
                                                           FROM vendor_payments vp 
                                                           JOIN vendors v ON vp.vendor_id = v.id 
                                                           WHERE vp.company_id = ? AND vp.status = 'pending' 
                                                           ORDER BY vp.payment_date DESC 
                                                           LIMIT 5";
                                    $stmt_pending_payments = $conn->prepare($sql_pending_payments);
                                    $stmt_pending_payments->execute([$company_id]);
                                    $pending_payments = $stmt_pending_payments->fetchAll();
                                    
                                    if(empty($pending_payments)):
                                    ?>
                                    <tr>
                                        <td colspan="3" class="text-center text-muted">No pending payments</td>
                                    </tr>
                                    <?php
                                    else:
                                        foreach($pending_payments as $payment):
                                    ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($payment['name']); ?></td>
                                        <td>$<?php echo number_format($payment['payment_amount'], 2); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></td>
                                    </tr>
                                    <?php 
                                        endforeach;
                                    endif; 
                                    ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="text-center mt-2">
                            <a href="vendors.php?tab=payments" class="btn btn-outline-primary btn-sm">View All Payments</a>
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
    const productsContainer = document.getElementById('productsContainer');
    const addProductBtn = document.getElementById('addProduct');
    const totalBillAmount = document.getElementById('totalBillAmount');
    
    // Calculate total bill amount
    function calculateTotalBill() {
        let total = 0;
        document.querySelectorAll('.product-row').forEach(row => {
            const quantity = parseFloat(row.querySelector('.quantity').value) || 0;
            const buyingPrice = parseFloat(row.querySelector('.buying-price').value) || 0;
            total += quantity * buyingPrice;
        });
        totalBillAmount.textContent = total.toFixed(2);
    }
    
    // Add product row
    addProductBtn.addEventListener('click', function() {
        const newRow = document.createElement('div');
        newRow.className = 'product-row row g-2 mb-2';
        newRow.innerHTML = `
            <div class="col-md-2">
                <select class="form-select product-select" name="product_id[]" required>
                    <option value="">Select Product</option>
                    <?php foreach($products as $product): ?>
                        <option value="<?php echo $product['id']; ?>" data-unit="<?php echo htmlspecialchars($product['unit']); ?>" data-price="<?php echo $product['price']; ?>">
                            <?php echo htmlspecialchars($product['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <input type="number" class="form-control quantity" name="quantity[]" placeholder="Qty" step="0.01" min="0" required>
            </div>
            <div class="col-md-2">
                <input type="number" class="form-control buying-price" name="buying_price[]" placeholder="Buying Price" step="0.01" min="0" required>
            </div>
            <div class="col-md-2">
                <input type="number" class="form-control price" name="price[]" placeholder="Selling Price" step="0.01" min="0">
            </div>
            <div class="col-md-2">
                <input type="date" class="form-control" name="expiry_date[]" placeholder="Expiry">
            </div>
            <div class="col-md-1">
                <input type="text" class="form-control" name="barcode[]" placeholder="Barcode">
            </div>
            <div class="col-md-1">
                <button type="button" class="btn btn-danger btn-sm remove-product">×</button>
            </div>
        `;
        productsContainer.appendChild(newRow);
        updateRemoveButtons();
        attachProductEvents(newRow);
        attachCalculationEvents(newRow);
    });
    
    // Remove product row
    function updateRemoveButtons() {
        const removeButtons = document.querySelectorAll('.remove-product');
        removeButtons.forEach(button => {
            button.addEventListener('click', function() {
                if(document.querySelectorAll('.product-row').length > 1) {
                    this.closest('.product-row').remove();
                    calculateTotalBill();
                }
            });
            button.disabled = document.querySelectorAll('.product-row').length === 1;
        });
    }
    
    // Attach events to product selects
    function attachProductEvents(row) {
        const productSelect = row.querySelector('.product-select');
        const sellingPriceInput = row.querySelector('.price');
        
        productSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const defaultPrice = selectedOption.getAttribute('data-price');
            if(defaultPrice && defaultPrice > 0 && !sellingPriceInput.value) {
                sellingPriceInput.value = defaultPrice;
            }
        });
    }
    
    // Attach calculation events
    function attachCalculationEvents(row) {
        const quantityInput = row.querySelector('.quantity');
        const buyingPriceInput = row.querySelector('.buying-price');
        
        [quantityInput, buyingPriceInput].forEach(input => {
            input.addEventListener('input', calculateTotalBill);
        });
    }
    
    // Attach events to existing rows
    document.querySelectorAll('.product-row').forEach(row => {
        attachProductEvents(row);
        attachCalculationEvents(row);
    });
    
    updateRemoveButtons();
});

function printStockIn() {
    const form = document.getElementById('stockInForm');
    const printWindow = window.open('', '_blank');
    const formData = new FormData(form);
    
    let printContent = `
        <html>
        <head>
            <title>Stock In Details</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .header { text-align: center; margin-bottom: 30px; }
                .details { margin-bottom: 20px; }
                table { width: 100%; border-collapse: collapse; }
                th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                th { background-color: #f8f9fa; }
                .total { font-weight: bold; }
            </style>
        </head>
        <body>
            <div class="header">
                <h2>Stock In Details</h2>
                <p>Batch: ${document.getElementById('batch_no').value}</p>
                <p>Date: ${document.getElementById('stock_in_date').value}</p>
                <p>Vendor: ${document.getElementById('vendor_id').options[document.getElementById('vendor_id').selectedIndex].text}</p>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Buying Price</th>
                        <th>Selling Price</th>
                        <th>Total</th>
                        <th>Expiry</th>
                    </tr>
                </thead>
                <tbody>
    `;
    
    let totalAmount = 0;
    const productRows = document.querySelectorAll('.product-row');
    
    productRows.forEach(row => {
        const productSelect = row.querySelector('.product-select');
        const quantity = row.querySelector('.quantity').value;
        const buyingPrice = row.querySelector('.buying-price').value;
        const sellingPrice = row.querySelector('.price').value;
        const expiry = row.querySelector('input[name="expiry_date[]"]').value;
        
        if(productSelect.value && quantity && buyingPrice) {
            const productName = productSelect.options[productSelect.selectedIndex].text;
            const total = (parseFloat(quantity) * parseFloat(buyingPrice)).toFixed(2);
            totalAmount += parseFloat(total);
            
            printContent += `
                <tr>
                    <td>${productName}</td>
                    <td>${quantity}</td>
                    <td>${parseFloat(buyingPrice).toFixed(2)}</td>
                    <td>${sellingPrice ? parseFloat(sellingPrice).toFixed(2) : 'N/A'}</td>
                    <td>${total}</td>
                    <td>${expiry || 'N/A'}</td>
                </tr>
            `;
        }
    });
    
    printContent += `
                </tbody>
                <tfoot>
                    <tr class="total">
                        <td colspan="4">Total Bill Amount</td>
                        <td colspan="2">$${totalAmount.toFixed(2)}</td>
                    </tr>
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 15px; color: #666;">
                            <strong>Payment Status: PENDING</strong><br>
                            <small>This amount will be payable to the vendor</small>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </body>
        </html>
    `;
    
    printWindow.document.write(printContent);
    printWindow.document.close();
    printWindow.print();
}
</script>

<?php include('footer.php'); ?>