// Function to fetch and display products
window.fetchAndDisplayProducts = async (targetElementId, category = '', isFeatured = false) => {
    const productsGrid = document.getElementById(targetElementId);
    if (!productsGrid) {
        console.error('Target element not found:', targetElementId);
        return;
    }

    productsGrid.innerHTML = '<div class="loading-spinner"></div>';

    let apiUrl = '/bakery/api/products.php';
    if (isFeatured) {
        apiUrl += '?featured=true';
    } else if (category) {
        apiUrl += `?category=${encodeURIComponent(category)}`;
    }

    try {
        const response = await fetch(apiUrl);
        if (!response.ok) {
            throw new Error(`HTTP error! Status: ${response.status}`);
        }
        const products = await response.json();

        productsGrid.innerHTML = '';

        if (!Array.isArray(products) || products.length === 0) {
            productsGrid.innerHTML = `<p>No ${isFeatured ? 'featured ' : ''}products found${category ? ' in this category' : ''}.</p>`;
            return;
        }

        products.forEach(product => {
            const productCard = `
                <div class="product-card">
                    <img src="${product.image}" alt="${product.name}" onerror="this.src='/bakery/public/images/placeholder.jpg'">
                    <h3>${product.name}</h3>
                    <p class="price">MWK ${parseFloat(product.price).toLocaleString('en-MW', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</p>
                    <p>${product.description}</p>
                    <button class="btn add-to-cart" data-product-id="${product.id}" ${product.stock <= 0 ? 'disabled' : ''}>
                        ${product.stock <= 0 ? 'Out of Stock' : 'Add to Cart'}
                    </button>
                </div>
            `;
            productsGrid.innerHTML += productCard;
        });

        attachAddToCartListeners();
    } catch (error) {
        console.error('Error fetching products:', error);
        productsGrid.innerHTML = `<p>Failed to load ${isFeatured ? 'featured ' : ''}products. Please try again later.</p>`;
    }
};

// Function to attach event listeners to "Add to Cart" buttons
function attachAddToCartListeners() {
    document.querySelectorAll('.add-to-cart').forEach(button => {
        button.removeEventListener('click', handleAddToCart);
        button.addEventListener('click', handleAddToCart);
    });
}

// Handler for "Add to Cart" button clicks
async function handleAddToCart(event) {
    const productId = event.target.dataset.productId;
    const quantity = 1;

    try {
        const response = await fetch('/bakery/api/cart.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ product_id: productId, quantity: quantity })
        });

        const result = await response.json();

        if (response.ok) {
            showToast(result.message || 'Product added to cart!');
            fetchCartCount();
        } else {
            showToast('Error: ' + (result.message || 'Failed to add to cart.'), 'error');
            if (response.status === 401) {
                window.location.href = '/bakery/login.php?redirect=cart.php';
            }
        }
    } catch (error) {
        console.error('Error adding to cart:', error);
        showToast('An error occurred while adding to cart. Please try again.', 'error');
    }
}

// Function to fetch and display cart items
window.fetchAndDisplayCart = async () => {
    const cartTableBody = document.querySelector('.cart-table tbody');
    const cartTotalElement = document.querySelector('.cart-table tfoot td:nth-child(4) strong');
    const checkoutButton = document.querySelector('.btn-checkout-container');

    if (!cartTableBody || !cartTotalElement) return;

    cartTableBody.innerHTML = '<tr><td colspan="5"><div class="loading-spinner"></div></td></tr>';

    try {
        const response = await fetch('/bakery/api/cart.php');
        if (!response.ok) {
            if (response.status === 401) {
                cartTableBody.innerHTML = '<tr><td colspan="5">Please <a href="/bakery/login.php?redirect=cart.php">log in</a> to view your cart.</td></tr>';
                if (checkoutButton) checkoutButton.style.display = 'none';
                return;
            }
            throw new Error(`HTTP error! Status: ${response.status}`);
        }

        const cartItems = await response.json();
        cartTableBody.innerHTML = '';
        let total = 0;

        if (cartItems.length === 0) {
            cartTableBody.innerHTML = '<tr><td colspan="5">Your cart is empty. <a href="/bakery/products.php">Start shopping!</a></td></tr>';
            if (checkoutButton) checkoutButton.style.display = 'none';
        } else {
            cartItems.forEach(item => {
                const subtotal = item.quantity * parseFloat(item.product_price);
                total += subtotal;
                const row = `
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center;">
                                <img src="${item.product_image}" alt="${item.product_name}" style="width: 50px; height: 50px; object-fit: cover; margin-right: 10px;" onerror="this.src='/bakery/public/images/placeholder.jpg'">
                                ${item.product_name}
                            </div>
                        </td>
                        <td>MWK ${parseFloat(item.product_price).toLocaleString('en-MW', { minimumFractionDigits: 2 })}</td>
                        <td>
                            <input type="number" class="quantity-input" value="${item.quantity}" min="1" max="${item.product_stock}" data-cart-item-id="${item.cart_item_id}">
                        </td>
                        <td>MWK ${subtotal.toLocaleString('en-MW', { minimumFractionDigits: 2 })}</td>
                        <td><button class="btn btn-remove" data-cart-item-id="${item.cart_item_id}">Remove</button></td>
                    </tr>
                `;
                cartTableBody.innerHTML += row;
            });
            if (checkoutButton) checkoutButton.style.display = 'block';
        }

        cartTotalElement.textContent = `MWK ${total.toLocaleString('en-MW', { minimumFractionDigits: 2 })}`;
        attachCartItemListeners();
        fetchCartCount();
    } catch (error) {
        console.error('Error fetching cart:', error);
        cartTableBody.innerHTML = '<tr><td colspan="5">Failed to load cart. Please try again.</td></tr>';
        if (checkoutButton) checkoutButton.style.display = 'none';
    }
};

// Function to attach event listeners to cart item buttons/inputs
function attachCartItemListeners() {
    document.querySelectorAll('.quantity-input').forEach(input => {
        input.removeEventListener('change', handleUpdateCartQuantity);
        input.addEventListener('change', handleUpdateCartQuantity);
    });

    document.querySelectorAll('.btn-remove').forEach(button => {
        button.removeEventListener('click', handleRemoveCartItem);
        button.addEventListener('click', handleRemoveCartItem);
    });
}

// Handler for updating cart item quantity
async function handleUpdateCartQuantity(event) {
    const cartItemId = event.target.dataset.cartItemId;
    const newQuantity = parseInt(event.target.value);

    if (isNaN(newQuantity) || newQuantity < 1) {
        showToast('Quantity must be at least 1.', 'error');
        window.fetchAndDisplayCart();
        return;
    }

    try {
        const response = await fetch('/bakery/api/cart.php', {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ cart_item_id: cartItemId, quantity: newQuantity })
        });

        const result = await response.json();

        if (response.ok) {
            showToast(result.message || 'Cart updated.');
            window.fetchAndDisplayCart();
        } else {
            showToast('Error: ' + (result.message || 'Failed to update cart.'), 'error');
            window.fetchAndDisplayCart();
        }
    } catch (error) {
        console.error('Error updating cart:', error);
        showToast('An error occurred while updating cart. Please try again.', 'error');
        window.fetchAndDisplayCart();
    }
}

// Handler for removing cart item
async function handleRemoveCartItem(event) {
    const cartItemId = event.target.dataset.cartItemId;

    if (!confirm('Are you sure you want to remove this item?')) return;

    try {
        const response = await fetch('/bakery/api/cart.php', {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ cart_item_id: cartItemId })
        });

        const result = await response.json();

        if (response.ok) {
            showToast(result.message || 'Item removed from cart.');
            window.fetchAndDisplayCart();
        } else {
            showToast('Error: ' + (result.message || 'Failed to remove item.'), 'error');
        }
    } catch (error) {
        console.error('Error removing item:', error);
        showToast('An error occurred while removing item. Please try again.', 'error');
    }
}

// Function to fetch and update cart count
async function fetchCartCount() {
    const cartCountElement = document.getElementById('cart-count');
    if (!cartCountElement) return;

    try {
        const response = await fetch('/bakery/api/cart.php');
        if (!response.ok) {
            if (response.status === 401) {
                cartCountElement.textContent = '0';
                return;
            }
            throw new Error(`HTTP error! Status: ${response.status}`);
        }
        const cartItems = await response.json();
        const count = cartItems.reduce((sum, item) => sum + parseInt(item.quantity), 0);
        cartCountElement.textContent = count;
    } catch (error) {
        console.error('Error fetching cart count:', error);
        cartCountElement.textContent = '0';
    }
}
// Ensure showToast is available
function showToast(message, type = 'success') {
    console.log('Toast:', message, type);
    if (typeof Toastify === 'undefined') {
        alert(message);
    } else {
        Toastify({
            text: message,
            duration: 3000,
            style: { background: type === 'success' ? '#4caf50' : '#f44336' }
        }).showToast();
    }
}

// Toast notification function (fallback to alert if Toastify not included)
function showToast(message, type = 'success') {
    if (typeof Toastify === 'undefined') {
        alert(message);
    } else {
        Toastify({
            text: message,
            duration: 3000,
            style: { background: type === 'success' ? '#4caf50' : '#f44336' }
        }).showToast();
    }
}

document.addEventListener('DOMContentLoaded', fetchCartCount);