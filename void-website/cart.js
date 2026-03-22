// cart.js - Handles cart sidebar, add/remove, and sync with backend

document.addEventListener('DOMContentLoaded', function() {
    const openCart = document.getElementById('cart-btn');
    const closeCart = document.getElementById('cart-close');
    const cartContent = document.getElementById('cart-content');
    const totalPrice = document.getElementById('total-price');
    const addToCartBtn = document.getElementById('add-to-cart-btn');
    const sizeSelect = document.getElementById('size');

    // Determine correct path to cart_api.php and asset prefix
    function getApiPath() {
        // If current path includes /Products/, use ../cart_api.php, else cart_api.php
        return window.location.pathname.includes('/Products/') ? '../cart_api.php' : 'cart_api.php';
    }
    function getAssetPrefix() {
        return window.location.pathname.includes('/Products/') ? '../' : '';
    }

    function renderCart() {
        fetch(getApiPath() + '?action=get')
            .then(res => {
                if (!res.ok) throw new Error('Cart API fetch failed');
                return res.json();
            })
            .then(items => {
                cartContent.innerHTML = '';
                let total = 0;
                if (items.length === 0) {
                    cartContent.innerHTML = '<p class="empty-cart">Your cart is empty.</p>';
                } else {
                    const assetPrefix = getAssetPrefix();
                    items.forEach((item, idx) => {
                        // For demo, price is hardcoded. In production, fetch from DB.
                        let price = 350;
                        if (item.product === 'Philemon' || item.product === 'Evoker') price = 400;
                        if (item.product === 'Bubbles') price = 300;
                        let subtotal = price * item.quantity;
                        total += subtotal;
                        // Try image with spaces, fallback to no spaces if not found
                        const imgWithSpaces = `${assetPrefix}${item.product}.png`;
                        const imgNoSpaces = `${assetPrefix}${item.product.replace(/\s+/g, '')}.png`;
                        cartContent.innerHTML += `
                        <div class="cart-box">
                            <img src="${imgWithSpaces}" class="cart-img" onerror="this.onerror=null;this.src='${imgNoSpaces}';">
                            <div class="cart-detail">
                                <h2 class="cart-product-title">${item.product} (${item.size})</h2>
                                <span class="cart-price">₱${price}.00</span>
                                <div class="cart-quantity">
                                    <button class="decrement" data-key="${item.product}_${item.size}">-</button>
                                    <span class="number">${item.quantity}</span>
                                    <button class="increment" data-key="${item.product}_${item.size}">+</button>
                                </div>
                            </div>
                            <img src="${assetPrefix}Icons/trash.png" class="v-cart-remove remove-item" data-key="${item.product}_${item.size}">
                        </div>`;
                    });
                }
                totalPrice.textContent = `₱${total}`;
            })
            .catch(err => {
                cartContent.innerHTML = '<p class="empty-cart" style="color:red;">Cart failed to load.<br>' + err.message + '</p>';
            });
    }

    if (openCart) openCart.onclick = function() {
        document.getElementById('cart').classList.add('cart-active');
        renderCart();
    };

    if (closeCart) closeCart.onclick = function() {
        document.getElementById('cart').classList.remove('cart-active');
    };

    // Redirect to checkout page on button click
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('btn-buy')) {
            // If in /Products/, go up one level
            if (window.location.pathname.includes('/Products/')) {
                window.location.href = '../Checkout.php';
            } else {
                window.location.href = 'Checkout.php';
            }
        }
    });

    if (addToCartBtn) addToCartBtn.onclick = function() {
        const size = sizeSelect.value;
        if (!size) { alert('Please select a size.'); return; }
        // Map short code to full DB value
        const sizeMap = { s: 'Small', m: 'Medium', l: 'Large', xl: 'Extra Large' };
        const dbSize = sizeMap[size.toLowerCase()] || size;
        // Get product name from page
        let product = '';
        const h1 = document.querySelector('.product-info h1');
        if (h1) product = h1.textContent.trim();
        fetch(getApiPath(), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=add&product=${encodeURIComponent(product)}&size=${encodeURIComponent(dbSize)}&quantity=1`
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                renderCart();
                alert('Added to cart!');
                location.reload(); // To update stock
            } else {
                alert(data.error || 'Failed to add to cart');
            }
        });
    };

    cartContent.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-item')) {
            const key = e.target.getAttribute('data-key');
            fetch(getApiPath(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=remove&key=${key}`
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    renderCart(); // Do NOT close cart
                }
            });
        }
        if (e.target.classList.contains('increment')) {
            const key = e.target.getAttribute('data-key');
            // Get product and size from key
            const [product, ...sizeArr] = key.split('_');
            const size = sizeArr.join('_');
            fetch(getApiPath(), {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=add&product=${encodeURIComponent(product)}&size=${encodeURIComponent(size)}&quantity=1`
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    renderCart();
                } else {
                    alert(data.error || 'Failed to add more');
                }
            });
        }
        if (e.target.classList.contains('decrement')) {
            const key = e.target.getAttribute('data-key');
            // Get product and size from key
            const [product, ...sizeArr] = key.split('_');
            const size = sizeArr.join('_');
            // Remove one item by first removing, then re-adding if quantity > 1
            fetch(getApiPath() + '?action=get')
                .then(res => res.json())
                .then(items => {
                    const item = items.find(i => i.product === product && i.size === size);
                    if (item && item.quantity > 1) {
                        // Remove all, then re-add with quantity-1
                        fetch(getApiPath(), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: `action=remove&key=${key}`
                        })
                        .then(() => {
                            fetch(getApiPath(), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                body: `action=add&product=${encodeURIComponent(product)}&size=${encodeURIComponent(size)}&quantity=${item.quantity-1}`
                            })
                            .then(() => renderCart());
                        });
                    } else if (item && item.quantity === 1) {
                        // Just remove
                        fetch(getApiPath(), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: `action=remove&key=${key}`
                        })
                        .then(() => renderCart());
                    }
                });
        }
    });
});
