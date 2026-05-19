// register.js – fetch-based registration (replaces localStorage version)

function showAlert(id, message, type) {
  const el = document.getElementById(id);
  el.textContent = message;
  el.className = `alert ${type}`;
  el.classList.remove('hidden');
  setTimeout(() => el.classList.add('hidden'), 4000);
}

document.getElementById('register-btn').addEventListener('click', async () => {
  const id        = document.getElementById('reg-id').value.trim();
  const lastname  = document.getElementById('reg-lastname').value.trim();
  const firstname = document.getElementById('reg-firstname').value.trim();
  const middlename= document.getElementById('reg-middlename').value.trim();
  const course    = document.getElementById('reg-course').value;
  const level     = document.getElementById('reg-level').value;
  const password  = document.getElementById('reg-password').value;
  const confirm   = document.getElementById('reg-confirm').value;
  const email     = document.getElementById('reg-email').value.trim();
  const address   = document.getElementById('reg-address').value.trim();
  const btn       = document.getElementById('register-btn');

  if (!id || !lastname || !firstname || !course || !email || !password) {
    showAlert('register-alert', 'Please fill in all required fields.', 'error');
    return;
  }
  if (password.length < 6) {
    showAlert('register-alert', 'Password must be at least 6 characters.', 'error');
    return;
  }
  if (password !== confirm) {
    showAlert('register-alert', 'Passwords do not match.', 'error');
    return;
  }

  btn.textContent = 'Registering…';
  btn.disabled = true;

  try {
    const form = new FormData();
    form.append('id', id);
    form.append('firstname', firstname);
    form.append('lastname', lastname);
    form.append('middlename', middlename);
    form.append('course', course);
    form.append('level', level);
    form.append('email', email);
    form.append('address', address);
    form.append('password', password);
    form.append('confirm', confirm);

    const res  = await fetch('api/register.php', { method: 'POST', body: form });
    const data = await res.json();

    if (data.success) {
      showAlert('register-alert', 'Registration successful! Redirecting to login…', 'success');
      setTimeout(() => { window.location.href = 'index.html'; }, 2000);
    } else {
      showAlert('register-alert', data.error || 'Registration failed.', 'error');
    }
  } catch (err) {
    showAlert('register-alert', 'Server error. Make sure XAMPP is running.', 'error');
  } finally {
    btn.textContent = 'Register';
    btn.disabled = false;
  }
});