<?php
include_once '../../config/dbInventory.php';
$productName = 'Philemon';
$stmt = $conn->prepare('SELECT product_size, stock FROM products WHERE product_name=?');
$stmt->bind_param('s', $productName);
$stmt->execute();
$result = $stmt->get_result();
$stock = [];
while ($row = $result->fetch_assoc()) {
    $stock[strtolower($row['product_size'])] = $row['stock'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VOID</title>
    <link rel="stylesheet" href="../index_design.css">
    <link rel="icon" type="image/png" href="../Void_Logo_W.png">
</head>
<body>
    <div class="topbar">
        <div class="logo">
            <a href="../Index.php" class="logo-link">
                <img src="../Void_Logo.png" alt="VOID logo">
            </a>
        </div>
        <nav>
            <a href="../Index.php" class="link">HOME</a>
            <a href="../All_Products.php" class="link">ALL PRODUCTS</a>
            <a href="../Apparel.php" class="link">APPAREL</a>
        </nav>
        <div class="nav-icons">
            <a href="../Search.php"><img src="../Icons/Search.png" alt="Search"></a>
            <a href="#" id="cart-btn"><img src="../Icons/Cart.png" alt="Cart"></a>
            <a href="../Profile.php"><img src="../Icons/User.png" alt="Profile"></a>
        </div>
    </div>
    <div class="cart" id="cart">
        <h2 class="cart-title">Your Cart</h2>
        <div class="cart-content" id="cart-content"></div>
        <div class="total">
            <div class="total-title">Total:</div>
            <div class="total-price" id="total-price">₱0</div>
        </div>
        <button class="btn-buy">Check Out</button>
        <img src="../Icons/close.png" class="v-cart-close" id="cart-close">
    </div>
    <div class="product-detail">
        <img src="../Philemon.png" alt="Philemon" class="product-image">
        <div class="product-info">
            <h1>Philemon</h1>
            <p class="price">₱400.00</p>
            <p class="description">Oversized cotton tee, drop shoulder construction, stippled anime-style character illustration with butterfly motif and "The butterfly, guiding transformation, embodying growth" typography at center chest.</p>
            <div class="product-options">
                <div class="option-group">
                    <label for="size">Size</label>
                    <select id="size" class="option-select">
                        <option value="">Select Size</option>
                        <option value="s">S (Stock: <?php echo $stock['small'] ?? 0; ?>)</option>
                        <option value="m">M (Stock: <?php echo $stock['medium'] ?? 0; ?>)</option>
                        <option value="l">L (Stock: <?php echo $stock['large'] ?? 0; ?>)</option>
                        <option value="xl">XL (Stock: <?php echo $stock['extra large'] ?? 0; ?>)</option>
                    </select>
                </div>
            </div>
            <button class="add-to-cart" id="add-to-cart-btn">Add to Cart</button>
            <div class="size-chart">
                <h3>Size Chart</h3>
                <div class="size-chart-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Size (INT)</th>
                                <th>Width <span class="muted">(inch)</span></th>
                                <th>Top Length <span class="muted">(inch)</span></th>
                                <th>Sleeve Length <span class="muted">(inch)</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td>S</td><td>20</td><td>26.5</td><td>9.5</td></tr>
                            <tr><td>M</td><td>21</td><td>27.5</td><td>10</td></tr>
                            <tr><td>L</td><td>22</td><td>28</td><td>10.5</td></tr>
                            <tr><td>XL</td><td>23</td><td>29.5</td><td>11</td></tr>
                        </tbody>
                    </table>
                    <p class="size-note">The measurements may vary slightly.</p>
                </div>
            </div>
        </div>
    </div>
    <footer class="footer">
        <div class="footer-content">
            <img src="../Void_Logo_W.png" alt="VOID logo" class="footer-logo">
            <div class="footer-links">
                <a href="#">About</a>
                <a href="#">Contact</a>
                <a href="#">Socials</a>
            </div>
            <p class="copyright">© 2024 VOID Clothing. All rights reserved.</p>
        </div>
    </footer>
    <script src="../script.js"></script>
    <script src="../cart.js"></script>
</body>
</html>