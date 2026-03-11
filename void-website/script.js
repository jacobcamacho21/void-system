const openCart = document.getElementById('cart-btn');
const closeCart = document.getElementById('cart-close');

openCart.onclick = function() {
    document.getElementById('cart').classList.add('cart-active');
}

closeCart.onclick = function() {
    document.getElementById('cart').classList.remove('cart-active');
}