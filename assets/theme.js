(function() {
  // Load saved theme
  const savedTheme = localStorage.getItem('theme') || 'light';
  document.documentElement.setAttribute('data-theme', savedTheme);

  // Function to toggle theme
  window.toggleTheme = function() {
    const currentTheme = document.documentElement.getAttribute('data-theme');
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    
    document.documentElement.setAttribute('data-theme', newTheme);
    localStorage.setItem('theme', newTheme);
    updateToggleIcon(newTheme);
  };

  function updateToggleIcon(theme) {
    const btn = document.getElementById('theme-toggle');
    if (btn) {
      btn.innerHTML = theme === 'dark' ? '🌙' : '☀️';
      btn.title = theme === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode';
    }
  }

  // Inject toggle button into navbar or dedicated container
  window.addEventListener('DOMContentLoaded', () => {
    const navLinks = document.querySelector('.nav-links');
    const container = document.getElementById('theme-toggle-container');
    
    if (navLinks || container) {
      const toggleBtn = document.createElement('button');
      toggleBtn.id = 'theme-toggle';
      toggleBtn.className = 'theme-toggle-btn';
      toggleBtn.onclick = window.toggleTheme;
      
      if (container) {
        container.appendChild(toggleBtn);
      } else if (navLinks) {
        // Insert before logout button or at the end
        const logoutBtn = navLinks.querySelector('.nav-logout') || navLinks.querySelector('#logout-btn');
        if (logoutBtn) {
          navLinks.insertBefore(toggleBtn, logoutBtn);
        } else {
          navLinks.appendChild(toggleBtn);
        }
      }
      
      updateToggleIcon(document.documentElement.getAttribute('data-theme'));
    }
  });

  // ==========================================
  // UNIFIED TOAST SYSTEM (GLOBAL)
  // ==========================================
  window.showGlobalToast = function(message, type = 'success') {
    let container = document.getElementById('global-toast-container');
    if (!container) {
      container = document.createElement('div');
      container.id = 'global-toast-container';
      document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `g-toast toast-${type}`;

    let iconHtml = '';
    if (type === 'success') {
      iconHtml = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>';
    } else if (type === 'error') {
      iconHtml = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>';
    } else {
      iconHtml = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>';
    }

    toast.innerHTML = `
      <div class="g-toast-icon">${iconHtml}</div>
      <div class="g-toast-content">${message}</div>
    `;

    container.appendChild(toast);

    setTimeout(() => {
      toast.classList.add('hiding');
      toast.addEventListener('animationend', () => {
        toast.remove();
        if (container.children.length === 0) container.remove();
      });
    }, 3000);
  };
})();
