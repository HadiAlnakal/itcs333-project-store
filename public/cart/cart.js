'use strict';

async function loadCart() {
  const res = await apiFetch('/api/cart');
  if (!res) return;
  if (res.status === 401) {
    showBanner('Please log in to see your cart.');
    return;
  }
  const body = await res.json();
  const tbody = document.getElementById('cart-body');
  tbody.innerHTML = body.data.map((l) => `
    <tr>
      <td>#${l.product_id}</td>
      <td>$${Number(l.unit_price).toFixed(2)}</td>
      <td>
        <input type="number" min="1" value="${l.qty}"
               onchange="updateQty(${l.id}, this.value)">
      </td>
      <td>$${Number(l.subtotal).toFixed(2)}</td>
      <td><button onclick="removeLine(${l.id})">Remove</button></td>
    </tr>`).join('');
  document.getElementById('cart-total').textContent = Number(body.total).toFixed(2);
}

async function updateQty(id, qty) {
  const res = await apiFetch('/api/cart/' + id, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ qty: Number(qty) }),
  });
  if (res && res.status === 422) showBanner('Quantity must be at least 1.');
  loadCart();
}

async function removeLine(id) {
  await apiFetch('/api/cart/' + id, { method: 'DELETE' });
  loadCart();
}

document.addEventListener('DOMContentLoaded', loadCart);