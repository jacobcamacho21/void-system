<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Products</title>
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


    <div class="products">
        <div class="product-card">
            <a href="Products/NoSignal.php">
            <img src="NoSignal.png" alt="No Signal"></a>
            <h3>No Signal</h3>
            <p>₱350.00</p>
        </div>

        <div class="product-card">
            <a href="Products/Philemon.php">
            <img src="Philemon.png" alt="Philemon"></a>
            <h3>Philemon</h3>
            <p>₱400.00</p>
        </div>

        <div class="product-card">
            <a href="Products/Time.php">
            <img src="Time.png" alt="Time"></a>
            <h3>Time</h3>
            <p>₱400.00</p>
        </div>

        <div class="product-card">
            <a href="Products/Temperance.php">
            <img src="Temperance.png" alt="Temperance"></a>
            <h3>Temperance</h3>
            <p>₱350.00</p>
        </div>

        <div class="product-card">
            <a href="Products/Bubbles.php">
            <img src="Bubbles.png" alt="Bubbles"></a>
            <h3>Bubbles</h3>
            <p>₱300.00</p>
        </div>

        <div class="product-card">
            <a href="Products/Evoker.php">
            <img src="Evoker.png" alt="Evoker"></a>
            <h3>Evoker</h3>
            <p>₱400.00</p>
        </div>

        <div class="product-card">
            <a href="Products/Ghost Mode.php">
            <img src="Ghost Mode.png" alt="Ghost Mode"></a>
            <h3>Ghost Mode</h3>
            <p>₱350.00</p>
        </div>

        <div class="product-card">
            <a href="Products/Alice.php">
            <img src="Alice.png" alt="Alice"></a>
            <h3>Alice</h3>
            <p>₱350.00</p>
        </div>
    </div>
    <p class="copyright">
            © 2024 VOID Clothing. All rights reserved.
        </p>
    </div>
</footer>

<script src="cart.js"></script>

</body>
</html>