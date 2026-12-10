'use strict';

function accountMessage(message) {
  document.getElementById('message').textContent = message;
}

async function refreshAccount() {
  const response = await apiFetch('/api/auth/me');
  if (!response) return;
  const info = document.getElementById('session-info');
  if (response.status === 401) {
    info.textContent = 'Not logged in.';
    return;
  }
  if (!response.ok) {
    accountMessage('Unable to check login.');
    return;
  }
  const user = await response.json();
  info.textContent = 'Logged in as ' + user.username;
}

document.getElementById('register-form').addEventListener('submit', async function (event) {
  event.preventDefault();
  const username = document.getElementById('register-username').value;
  const password = document.getElementById('register-password').value;
  const response = await apiFetch('/api/auth/register', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({username: username, password: password})
  });
  if (!response) return;
  if (response.status === 201) {
    accountMessage('Registered successfully. Please log in.');
    document.getElementById('login-username').value = username;
  } else if (response.status === 409) {
    accountMessage('Username already taken.');
  } else {
    accountMessage('Registration failed. Check your details.');
  }
});

document.getElementById('login-form').addEventListener('submit', async function (event) {
  event.preventDefault();
  const username = document.getElementById('login-username').value;
  const password = document.getElementById('login-password').value;
  const response = await apiFetch('/api/auth/login', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({username: username, password: password})
  });
  if (!response) return;
  if (response.ok) {
    accountMessage('Login successful. You can now use the cart.');
    document.getElementById('login-password').value = '';
    await refreshAccount();
  } else {
    accountMessage('Incorrect username or password.');
  }
});

document.getElementById('logout-button').addEventListener('click', async function () {
  const response = await apiFetch('/api/auth/logout', {method: 'POST'});
  if (!response) return;
  accountMessage(response.ok ? 'Logged out.' : 'Could not log out.');
  await refreshAccount();
});

refreshAccount();
