'use strict';

let editingId = null;

function showMessage(text) {
  document.getElementById('admin-message').textContent = text;
}

function addCell(row, text) {
  const cell = document.createElement('td');
  cell.textContent = text;
  row.appendChild(cell);
  return cell;
}

async function loadCategories() {
  const response = await apiFetch('/api/catalog/categories');
  if (!response || !response.ok) return;
  const result = await response.json();
  const select = document.getElementById('category');
  select.innerHTML = '';
  result.data.forEach(function (category) {
    const option = document.createElement('option');
    option.value = category.id;
    option.textContent = category.name;
    select.appendChild(option);
  });
}

async function loadProducts() {
  const response = await apiFetch('/api/catalog/products');
  if (!response || !response.ok) return;
  const result = await response.json();
  const rows = document.getElementById('product-rows');
  rows.innerHTML = '';
  result.data.forEach(function (product) {
    const row = document.createElement('tr');
    addCell(row, product.id);
    addCell(row, product.name);
    addCell(row, '$' + Number(product.price).toFixed(2));
    addCell(row, product.stock);

    const actions = addCell(row, '');
    const editButton = document.createElement('button');
    editButton.textContent = 'Edit';
    editButton.addEventListener('click', function () { startEdit(product); });
    actions.appendChild(editButton);

    const deleteButton = document.createElement('button');
    deleteButton.textContent = 'Delete';
    deleteButton.addEventListener('click', function () { deleteProduct(product); });
    actions.appendChild(deleteButton);

    rows.appendChild(row);
  });
}

// returns false when the user is not an admin
async function loadReport() {
  const response = await apiFetch('/api/admin/reports/sales');
  if (!response) return false;
  if (response.status === 401 || response.status === 403) {
    document.getElementById('admin-area').style.display = 'none';
    showMessage('Admins only. Log in with an admin account on the Account page.');
    return false;
  }
  if (!response.ok) {
    showMessage('Unable to load the sales report.');
    return true;
  }
  const report = await response.json();
  const rows = document.getElementById('sales-rows');
  rows.innerHTML = '';
  report.data.forEach(function (sale) {
    const row = document.createElement('tr');
    addCell(row, '#' + sale.order_id);
    addCell(row, sale.user_id);
    addCell(row, '$' + Number(sale.total).toFixed(2));
    addCell(row, sale.created_at);
    rows.appendChild(row);
  });
  document.getElementById('revenue').textContent =
    'Total revenue: $' + Number(report.revenue).toFixed(2);
  return true;
}

function startEdit(product) {
  editingId = product.id;
  document.getElementById('name').value = product.name;
  document.getElementById('category').value = product.category_id;
  document.getElementById('price').value = product.price;
  document.getElementById('stock').value = product.stock;
  document.getElementById('form-title').textContent = 'Edit product #' + product.id;
  document.getElementById('save-button').textContent = 'Save changes';
}

function resetForm() {
  editingId = null;
  document.getElementById('product-form').reset();
  document.getElementById('form-title').textContent = 'Add product';
  document.getElementById('save-button').textContent = 'Add product';
}

async function deleteProduct(product) {
  if (!confirm('Delete ' + product.name + '?')) return;
  const response = await apiFetch('/api/admin/products/' + product.id, { method: 'DELETE' });
  if (!response) return;
  if (response.status === 409) {
    showMessage('Cannot delete ' + product.name + ', it is in a cart or an order.');
    return;
  }
  if (!response.ok) {
    showMessage('Delete failed.');
    return;
  }
  showMessage('Deleted ' + product.name + '.');
  loadProducts();
}

document.getElementById('product-form').addEventListener('submit', async function (event) {
  event.preventDefault();
  const product = {
    name: document.getElementById('name').value,
    category_id: Number(document.getElementById('category').value),
    price: Number(document.getElementById('price').value),
    stock: Number(document.getElementById('stock').value)
  };
  const url = editingId === null ? '/api/admin/products' : '/api/admin/products/' + editingId;
  const response = await apiFetch(url, {
    method: editingId === null ? 'POST' : 'PUT',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify(product)
  });
  if (!response) return;
  if (response.status === 422) {
    const result = await response.json();
    const field = Object.keys(result.fields)[0];
    showMessage(field + ': ' + result.fields[field]);
    return;
  }
  if (!response.ok) {
    showMessage('Save failed.');
    return;
  }
  showMessage(editingId === null ? 'Product added.' : 'Product updated.');
  resetForm();
  loadProducts();
});

document.getElementById('cancel-button').addEventListener('click', resetForm);

document.addEventListener('DOMContentLoaded', async function () {
  const isAdmin = await loadReport();
  if (!isAdmin) return;
  loadCategories();
  loadProducts();
});
