// login.js – fetch-based login (replaces localStorage version)

function showAlert(id, message, type) {
  const el = document.getElementById(id);
  el.textContent = message;
  el.className = `alert ${type}`;
  el.classList.remove('hidden');
  setTimeout(() => el.classList.add('hidden'), 4000);
}

// Pre-fill remembered ID on load
window.addEventListener('load', () => {
  const remembered = localStorage.getItem('ccs_remembered');
  if (remembered) {
    document.getElementById('login-id').value = remembered;
    document.getElementById('remember-me').checked = true;
  }
});

// Login button
document.getElementById('login-btn').addEventListener('click', async () => {
  const id       = document.getElementById('login-id').value.trim();
  const password = document.getElementById('login-password').value;
  const btn      = document.getElementById('login-btn');

  if (!id || !password) {
    showAlert('login-alert', 'Please enter your ID Number and Password.', 'error');
    return;
  }

  btn.textContent = 'Logging in…';
  btn.disabled = true;

  try {
    const form = new FormData();
    form.append('id', id);
    form.append('password', password);

    const res  = await fetch('api/auth.php?action=login', { method: 'POST', body: form });
    const data = await res.json();

    if (!data.success) {
      showAlert('login-alert', data.error || 'Invalid ID Number or Password.', 'error');
      return;
    }

    // Remember me
    if (document.getElementById('remember-me').checked) {
      localStorage.setItem('ccs_remembered', id);
    } else {
      localStorage.removeItem('ccs_remembered');
    }

    if (data.role === 'admin') {
      window.location.href = 'admin-dashboard.html';
    } else {
      window.location.href = 'dashboard.html';
    }
  } catch (err) {
    showAlert('login-alert', 'Server error. Make sure XAMPP is running.', 'error');
  } finally {
    btn.textContent = 'Login';
    btn.disabled = false;
  }
});

// Enter key
document.getElementById('login-password').addEventListener('keydown', (e) => {
  if (e.key === 'Enter') document.getElementById('login-btn').click();
});

// Forgot Password Logic
const forgotLink = document.querySelector('.forgot-link');
if (forgotLink) {
  forgotLink.addEventListener('click', (e) => {
    e.preventDefault();
    document.getElementById('forgot-modal').classList.remove('hidden');
    document.getElementById('forgot-alert').classList.add('hidden');
    document.getElementById('forgot-id').value = '';
    document.getElementById('forgot-email').value = '';
    document.getElementById('forgot-new-pw').value = '';
    document.getElementById('forgot-confirm-pw').value = '';
  });
}

const forgotClose = document.getElementById('forgot-close');
if (forgotClose) {
  forgotClose.addEventListener('click', () => {
    document.getElementById('forgot-modal').classList.add('hidden');
  });
}

const forgotBtn = document.getElementById('forgot-btn');
if (forgotBtn) {
  forgotBtn.addEventListener('click', async () => {
    const id = document.getElementById('forgot-id').value.trim();
    const email = document.getElementById('forgot-email').value.trim();
    const newPw = document.getElementById('forgot-new-pw').value;
    const confirmPw = document.getElementById('forgot-confirm-pw').value;
    const btn = document.getElementById('forgot-btn');
    
    if (!id || !email || !newPw || !confirmPw) {
      showAlert('forgot-alert', 'All fields are required.', 'error');
      return;
    }

    if (newPw !== confirmPw) {
      showAlert('forgot-alert', 'Passwords do not match.', 'error');
      return;
    }
    
    btn.textContent = 'Resetting...';
    btn.disabled = true;
    
    try {
      const form = new FormData();
      form.append('id', id);
      form.append('email', email);
      form.append('new_password', newPw);
      
      const res = await fetch('api/auth.php?action=reset_password', { method: 'POST', body: form });
      const data = await res.json();
      
      if (data.success) {
        showAlert('forgot-alert', 'Password reset successfully! You can now login.', 'success');
        setTimeout(() => {
          document.getElementById('forgot-modal').classList.add('hidden');
        }, 2000);
      } else {
        showAlert('forgot-alert', data.error || 'Failed to reset password.', 'error');
      }
    } catch(e) {
      showAlert('forgot-alert', 'Server error.', 'error');
    } finally {
      btn.textContent = 'Reset Password';
      btn.disabled = false;
    }
  });
  
  // Allow pressing Enter in the forgot password inputs to submit
  const forgotInputs = ['forgot-id', 'forgot-email', 'forgot-new-pw', 'forgot-confirm-pw'];
  forgotInputs.forEach(id => {
    const el = document.getElementById(id);
    if (el) {
      el.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') forgotBtn.click();
      });
    }
  });
}