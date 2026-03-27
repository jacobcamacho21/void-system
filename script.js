
document.getElementById('ordersTableBody').addEventListener('click', function(event) {
    const row = event.target.closest('.order-summary-row');
    if (row) {
        console.log('Row clicked!', row, row.getAttribute('data-order-details'));
    }
});

document.addEventListener('DOMContentLoaded', function () {
    const orderModal = document.getElementById('orderModal');
    const orderDetailsModal = document.getElementById('orderDetailsModal');

    const orderItems = [];
    const orderProductCatalog = (window.orderProductCatalog && typeof window.orderProductCatalog === 'object') ? window.orderProductCatalog : {};

    function openOrderModal() {
        orderModal.style.display = 'block';
    }

    function closeOrderModal() {
        orderModal.style.display = 'none';
    }

    function openOrderDetailsModal() {
        if (orderDetailsModal) {
            orderDetailsModal.style.display = 'block';
        }
    }

    function closeOrderDetailsModal() {
        if (orderDetailsModal) {
            orderDetailsModal.style.display = 'none';
        }
    }

    function updateCustomerDetails() {
        const customerSelect = document.getElementById('customer_id');
        const detailName = document.getElementById('detailName');
        const detailContact = document.getElementById('detailContact');
        const detailAddress = document.getElementById('detailAddress');

        if (!customerSelect || !detailName || !detailContact || !detailAddress) {
            return;
        }

        const selectedOption = customerSelect.options[customerSelect.selectedIndex];

        if (!selectedOption || selectedOption.value === '') {
            detailName.textContent = 'No customer selected';
            detailContact.textContent = '-';
            detailAddress.textContent = '-';
            return;
        }

        detailName.textContent = selectedOption.dataset.name || '-';
        detailContact.textContent = selectedOption.dataset.contact || '-';
        detailAddress.textContent = selectedOption.dataset.address || '-';
    }

    function formatCurrency(value) {
        return '₱' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function renderOrderDetails(details) {
        const detailsOrderId = document.getElementById('detailsOrderId');
        const detailsCreatedAt = document.getElementById('detailsCreatedAt');
        const detailsItemsTableBody = document.getElementById('detailsItemsTableBody');
        const detailsSubtotal = document.getElementById('detailsSubtotal');
        const detailsShipping = document.getElementById('detailsShipping');
        const detailsTax = document.getElementById('detailsTax');
        const detailsTotal = document.getElementById('detailsTotal');
        const detailsCustomerName = document.getElementById('detailsCustomerName');
        const detailsCustomerAddress = document.getElementById('detailsCustomerAddress');
        const detailsTotalQty = document.getElementById('detailsTotalQty');
        const detailsDeleteOrderRef = document.getElementById('detailsDeleteOrderRef');
        const detailsDeleteOrderId = document.getElementById('detailsDeleteOrderId');

        if (!detailsOrderId || !detailsCreatedAt || !detailsItemsTableBody || !detailsSubtotal || !detailsTax || !detailsTotal || !detailsCustomerName || !detailsTotalQty) {
            return;
        }

        detailsOrderId.textContent = String(details.order_id || '-');
        detailsCreatedAt.textContent = details.created_at || '-';
        detailsCustomerName.textContent = details.customer_name || '-';
        if (detailsCustomerAddress) {
            detailsCustomerAddress.textContent = details.customer_address || '-';
        }
        detailsTotalQty.textContent = String(details.total_qty || 0);

        if (detailsDeleteOrderRef && detailsDeleteOrderId) {
            detailsDeleteOrderRef.value = String(details.delete_order_ref || '');
            detailsDeleteOrderId.value = String(details.delete_order_id || '');
        }

        const items = Array.isArray(details.items) ? details.items : [];
        if (items.length === 0) {
            detailsItemsTableBody.innerHTML = '<tr><td colspan="5" class="orders-empty-items">No items.</td></tr>';
        } else {
            detailsItemsTableBody.innerHTML = '';
            items.forEach(function (item) {
                const row = document.createElement('tr');
                const quantity = Number(item.quantity || 0);
                const unitPrice = Number(item.unit_price || 0);
                const lineTotal = Number(item.line_total || quantity * unitPrice);
                const size = String(item.product_size || '-');

                row.innerHTML =
                    '<td>' + (item.product_name || '-') + '</td>' +
                    '<td>' + size + '</td>' +
                    '<td>' + quantity + '</td>' +
                    '<td>' + formatCurrency(unitPrice) + '</td>' +
                    '<td>' + formatCurrency(lineTotal) + '</td>';
                detailsItemsTableBody.appendChild(row);
            });
        }

        const subtotal = Number(details.subtotal || 0);
        const shipping = 50;
        detailsSubtotal.textContent = formatCurrency(subtotal);
        if (detailsShipping) {
            detailsShipping.textContent = formatCurrency(shipping);
        }
        detailsTax.textContent = formatCurrency(Number(details.tax || 0));
        detailsTotal.textContent = formatCurrency(subtotal + shipping);
    }

    function updateOrderSummary() {
        const subtotalElement = document.getElementById('summarySubtotal');
        const taxElement = document.getElementById('summaryTax');
        const totalElement = document.getElementById('summaryTotal');
        const orderItemsInput = document.getElementById('order_items');

        if (!subtotalElement || !taxElement || !totalElement || !orderItemsInput) {
            return;
        }

        let subtotal = 0;
        orderItems.forEach(function (item) {
            subtotal += item.price * item.quantity;
        });

        const tax = subtotal * 0.10;
        const total = subtotal + tax;

        subtotalElement.textContent = formatCurrency(subtotal);
        taxElement.textContent = formatCurrency(tax);
        totalElement.textContent = formatCurrency(total);

        const payload = orderItems.map(function (item) {
            return {
                product_id: item.productId,
                product_name: item.name,
                product_size: item.size,
                quantity: item.quantity
            };
        });

        orderItemsInput.value = JSON.stringify(payload);
    }

    function renderOrderItems() {
        const tableBody = document.getElementById('orderItemsTableBody');
        if (!tableBody) {
            return;
        }

        if (orderItems.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="5" class="orders-empty-items">No items added.</td></tr>';
            updateOrderSummary();
            return;
        }

        tableBody.innerHTML = '';

        orderItems.forEach(function (item, index) {
            const row = document.createElement('tr');
            row.innerHTML =
                '<td>' + item.name + '</td>' +
                '<td>' + item.size + '</td>' +
                '<td>' + item.quantity + '</td>' +
                '<td>' + formatCurrency(item.price * item.quantity) + '</td>' +
                '<td><button type="button" class="orders-remove-btn" onclick="removeOrderItem(' + index + ')">✕</button></td>';
            tableBody.appendChild(row);
        });

        updateOrderSummary();
    }

    function populateProductSelector() {
        const productSelector = document.getElementById('product_selector');
        if (!productSelector) {
            return;
        }

        const productNames = Object.keys(orderProductCatalog).sort(function (a, b) {
            return a.localeCompare(b);
        });

        productSelector.innerHTML = '<option value="">Select product</option>';
        productNames.forEach(function (name) {
            const option = document.createElement('option');
            option.value = name;
            option.textContent = name;
            productSelector.appendChild(option);
        });
    }

    function populateSizeSelector() {
        const productSelector = document.getElementById('product_selector');
        const sizeSelector = document.getElementById('product_size_selector');
        if (!productSelector || !sizeSelector) {
            return;
        }

        const selectedName = productSelector.value;
        const variants = Array.isArray(orderProductCatalog[selectedName]) ? orderProductCatalog[selectedName] : [];

        sizeSelector.innerHTML = '<option value="">Select size</option>';
        variants.forEach(function (variant) {
            const sizeLabel = variant.size && String(variant.size).trim() !== '' ? String(variant.size) : 'N/A';
            const option = document.createElement('option');
            option.value = String(variant.id);
            option.dataset.name = selectedName;
            option.dataset.size = sizeLabel;
            option.dataset.price = String(variant.price || 0);
            option.dataset.stock = String(variant.stock || 0);

            if (Number(variant.stock || 0) <= 0) {
                option.disabled = true;
                option.textContent = sizeLabel + ' - Out of stock';
            } else {
                option.textContent = sizeLabel + ' (Stock: ' + Number(variant.stock || 0) + ')';
            }

            sizeSelector.appendChild(option);
        });
    }

    function addOrderItem() {
        const sizeSelector = document.getElementById('product_size_selector');
        const quantityInput = document.getElementById('product_quantity');

        if (!sizeSelector || !quantityInput) {
            return;
        }

        const selectedOption = sizeSelector.options[sizeSelector.selectedIndex];
        const quantity = Number(quantityInput.value || 0);

        if (!selectedOption || selectedOption.value === '' || quantity < 1) {
            return;
        }

        if (selectedOption.disabled) {
            alert('This product is out of stock.');
            return;
        }

        const productId = Number(selectedOption.value || 0);
        const name = selectedOption.dataset.name || '';
        const size = selectedOption.dataset.size || 'N/A';
        const price = Number(selectedOption.dataset.price || 0);
        const availableStock = Number(selectedOption.dataset.stock || 0);

        if (productId <= 0 || name === '') {
            return;
        }

        const existingItem = orderItems.find(function (item) {
            return item.productId === productId;
        });

        if (existingItem) {
            if (existingItem.quantity + quantity > availableStock) {
                alert('Insufficient stock for ' + name + '. Available: ' + availableStock + '.');
                return;
            }
            existingItem.quantity += quantity;
        } else {
            if (quantity > availableStock) {
                alert('Insufficient stock for ' + name + '. Available: ' + availableStock + '.');
                return;
            }
            orderItems.push({
                productId: productId,
                name: name,
                size: size,
                quantity: quantity,
                price: price
            });
        }

        quantityInput.value = '1';
        renderOrderItems();
    }

    function removeOrderItem(index) {
        orderItems.splice(index, 1);
        renderOrderItems();
    }

    window.openOrderModal = openOrderModal;
    window.closeOrderModal = closeOrderModal;
    window.closeOrderDetailsModal = closeOrderDetailsModal;
    window.updateCustomerDetails = updateCustomerDetails;
    window.removeOrderItem = removeOrderItem;

    const productSelector = document.getElementById('product_selector');
    if (productSelector) {
        populateProductSelector();
        productSelector.addEventListener('change', populateSizeSelector);
    }

    const confirmAddItemBtn = document.getElementById('confirm_add_item_btn');
    if (confirmAddItemBtn) {
        confirmAddItemBtn.addEventListener('click', addOrderItem);
    }

    const createOrderForm = document.getElementById('createOrderForm');
    if (createOrderForm) {
        createOrderForm.addEventListener('submit', function (event) {
            if (orderItems.length === 0) {
                event.preventDefault();
                alert('Please add at least one product.');
            }
        });
    }

    const orderSearch = document.getElementById('orderSearch');
    const ordersTableBody = document.getElementById('ordersTableBody');
    if (orderSearch && ordersTableBody) {
        function applyOrderSearch() {
            const query = orderSearch.value.toLowerCase().trim();
            const rows = ordersTableBody.querySelectorAll('tr');

            rows.forEach(function (row) {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        }

        orderSearch.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                applyOrderSearch();
            }
        });
    }

    // Use event delegation for order row clicks (no duplicate declaration)
    var ordersTableBodyEl = document.getElementById('ordersTableBody');
    if (ordersTableBodyEl) {
        ordersTableBodyEl.addEventListener('click', function(event) {
            const row = event.target.closest('.order-summary-row');
            if (!row || event.target.closest('.order-delete-form')) {
                return;
            }
            const rawDetails = row.getAttribute('data-order-details');
            if (!rawDetails) {
                return;
            }
            try {
                const details = JSON.parse(rawDetails);
                renderOrderDetails(details);
                openOrderDetailsModal();
            } catch (error) {
                console.error('Invalid order details payload', error);
            }
        });
    }

    window.addEventListener('click', function (event) {
        if (event.target === orderModal) {
            closeOrderModal();
        }
        if (orderDetailsModal && event.target === orderDetailsModal) {
            closeOrderDetailsModal();
        }
    });

    if (document.body && document.body.dataset.openOrderModal === '1') {
        openOrderModal();
    }

    renderOrderItems();
});