<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apparel</title>
    <link rel="stylesheet" href="index_design.css">
    <link rel="icon" type="image/png" href="Void_Logo_W.png">
</head>
<body>
    <?php session_name('ecommerce_session'); session_start(); ?>
    <div class="topbar">
        <div class="logo">
            <a href="Index.php" class="logo-link">
                <img src="Void_Logo.png" alt="VOID logo">
            </a>
        </div>
        <nav>
            <a href="Index.php" class="link">HOME</a>
            <a href="All_Products.php" class="link">ALL PRODUCTS</a>
            <a href="Apparel.php" class="link">APPAREL</a>
        </nav>
        <div class="nav-icons">
            <a href="Search.php"><img src="Icons/Search.png" alt="Search"></a>
            <a href="#" id="cart-btn"><img src="Icons/Cart.png" alt="Cart"></a>
            <?php
            if (isset($_SESSION['customer_username'])) {
                echo '<a href="Profile.php"><img src="Icons/User.png" alt="Profile"></a>';
            } else {
                echo '<a href="Login.php"><img src="Icons/User.png" alt="Profile"></a>';
            }
            ?>
        </div>
    </div>
    <div class="cart" id="cart">
        <h2 class="cart-title">Your Cart</h2>
        <div id="cart-content" class="cart-content"></div>
        <div class="total">
            <div class="total-title">Total:</div>
            <div id="total-price" class="total-price">₱0</div>
        </div>
        <button class="btn-buy">Check Out</button>
        <img src="Icons/close.png" class="v-cart-close" id="cart-close">
    </div>
    <footer class="footer">
    <div class="footer-content">
        <img src="Void_Logo_W.png" alt="VOID logo"class="footer-logo">

        <div class="footer-links">
            <a href="#">About</a>
            <a href="#">Contact</a>
            <a href="#">Socials</a>
        </div>

        <p class="copyright">
            © 2024 VOID Clothing. All rights reserved.
        </p>
    </div>
</footer>

<script src="cart.js"></script>


</body>
</html>