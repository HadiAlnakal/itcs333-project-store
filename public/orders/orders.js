'use strict';

async function loadOrders() {
  const list = document.getElementById('orders-list');
  const message = document.getElementById('orders-message');
  const response = await apiFetch('/api/orders');
  if (!response) return;
  list.innerHTML = '';
  if (response.status === 401) {
    message.textContent = 'Please log in to view your orders.';
    return;
  }
  if (!response.ok) {
    message.textContent = 'Unable to load orders.';
    return;
  }
  const result = await response.json();
  if (result.data.length === 0) {
    message.textContent = 'No orders yet.';
    return;
  }
  message.textContent = '';
  result.data.forEach(function (order) {
    const item = document.createElement('li');
    const button = document.createElement('button');
    button.textContent = 'Order #' + order.id + ' - $' + Number(order.total).toFixed(2);
    button.addEventListener('click', function () { loadOrderDetails(order.id); });
    item.appendChild(button);
    const date = document.createElement('span');
    date.textContent = ' ' + order.created_at;
    item.appendChild(date);
    list.appendChild(item);
  });
}

async function loadOrderDetails(id) {
  const details = document.getElementById('order-details');
  const response = await apiFetch('/api/orders/' + id);
  if (!response) return;
  details.innerHTML = '';
  if (!response.ok) {
    details.textContent = 'Unable to load order details.';
    return;
  }
  const order = await response.json();
  const heading = document.createElement('h3');
  heading.textContent = 'Order #' + order.id;
  details.appendChild(heading);
  const total = document.createElement('p');
  total.textContent = 'Total: $' + Number(order.total).toFixed(2);
  details.appendChild(total);
  const items = document.createElement('ul');
  order.items.forEach(function (line) {
    const item = document.createElement('li');
    item.textContent = 'Product #' + line.product_id + ' - Quantity: ' + line.qty +
      ' - Price: $' + Number(line.unit_price).toFixed(2);
    items.appendChild(item);
  });
  details.appendChild(items);
}

document.addEventListener('DOMContentLoaded', loadOrders);
