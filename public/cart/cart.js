'use strict';

async function loadCart() {
  const res = await apiFetch('/api/cart');
  if (!res) return;
  const tbody = document.getElementById('cart-body');
  const message = document.getElementById('cart-message');
  if (res.status === 401) {
    tbody.innerHTML = '';
    document.getElementById('cart-total').textContent = '0.00';
    message.textContent = 'Please log in to see your cart.';
    return;
  }
  if (!res.ok) {
    showBanner('Unable to load cart.');
    return;
  }
  const body = await res.json();
  tbody.innerHTML = '';
  body.data.forEach(function (line) {
    const tr = document.createElement('tr');
    const product = document.createElement('td');
    product.textContent = '#' + line.product_id;
    const price = document.createElement('td');
    price.textContent = '$' + Number(line.unit_price).toFixed(2);
    const qtyCell = document.createElement('td');
    const qtyInput = document.createElement('input');
    qtyInput.type = 'number';
    qtyInput.min = '1';
    qtyInput.value = line.qty;
    qtyInput.addEventListener('change', function () {
      updateQty(line.id, qtyInput.value);
    });
    qtyCell.appendChild(qtyInput);
    const subtotal = document.createElement('td');
    subtotal.textContent = '$' + Number(line.subtotal).toFixed(2);
    const buttonCell = document.createElement('td');
    const removeButton = document.createElement('button');
    removeButton.textContent = 'Remove';
    removeButton.addEventListener('click', function () {
      removeLine(line.id);
    });
    buttonCell.appendChild(removeButton);
    tr.appendChild(product);
    tr.appendChild(price);
    tr.appendChild(qtyCell);
    tr.appendChild(subtotal);
    tr.appendChild(buttonCell);
    tbody.appendChild(tr);
  });
  document.getElementById('cart-total').textContent = Number(body.total).toFixed(2);
}

async function updateQty(id, qty) {
  const res = await apiFetch('/api/cart/' + id, {
    method: 'PATCH',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({qty: Number(qty)})
  });
  if (!res) return;
  if (res.status === 422) {
    showBanner('Quantity must be at least 1.');
  } else if (!res.ok) {
    showBanner('Could not update quantity.');
  }
  await loadCart();
}

async function removeLine(id) {
  const res = await apiFetch('/api/cart/' + id, {method: 'DELETE'});
  if (!res) return;
  if (!res.ok) showBanner('Could not remove this item.');
  await loadCart();
}

async function checkout() {
  const message = document.getElementById('cart-message');
  const res = await apiFetch('/api/orders', {method: 'POST'});
  if (!res) return;
  if (res.status === 201) {
    const order = await res.json();
    message.textContent = 'Order #' + order.id + ' placed successfully.';
    await loadCart();
  } else if (res.status === 400) {
    message.textContent = 'Your cart is empty.';
  } else if (res.status === 401) {
    message.textContent = 'Please log in to check out.';
  } else if (res.status === 409) {
    message.textContent = 'Insufficient stock for one of the products.';
  } else {
    showBanner('Checkout failed.');
  }
}

document.getElementById('checkout-button').addEventListener('click', checkout);
document.addEventListener('DOMContentLoaded', loadCart);
