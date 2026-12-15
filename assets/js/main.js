/**
 * LabaMetric — Main JavaScript utilities
 */

document.addEventListener('DOMContentLoaded', () => {
  // Mobile Sidebar Toggle
  const mobileToggle = document.getElementById('mobileMenuToggle');
  const sidebar = document.getElementById('appSidebar');
  const sidebarBackdrop = document.getElementById('sidebarBackdrop');

  if (mobileToggle && sidebar) {
    mobileToggle.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      if (sidebarBackdrop) sidebarBackdrop.classList.toggle('active');
    });
  }

  if (sidebarBackdrop) {
    sidebarBackdrop.addEventListener('click', () => {
      if (sidebar) sidebar.classList.remove('open');
      sidebarBackdrop.classList.remove('active');
    });
  }

  // Rupiah Currency Input Formatter
  initRupiahInputs();
});

/**
 * Open Modal by ID
 */
function openModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) {
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
  }
}

/**
 * Close Modal by ID
 */
function closeModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) {
    modal.classList.remove('active');
    document.body.style.overflow = '';
  }
}

// Close modal when clicking outside dialog
document.addEventListener('click', (e) => {
  if (e.target.classList.contains('modal-overlay')) {
    e.target.classList.remove('active');
    document.body.style.overflow = '';
  }
});

/**
 * Format string/number to Indonesian Rupiah representation
 */
function formatRupiah(number) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0
  }).format(number);
}

/**
 * Clean Rupiah Input Formatter for all .input-rupiah elements
 */
function initRupiahInputs() {
  const rupiahInputs = document.querySelectorAll('.input-rupiah');
  rupiahInputs.forEach(input => {
    input.addEventListener('keyup', function(e) {
      let value = this.value.replace(/[^0-9]/g, '');
      if (value) {
        this.value = new Intl.NumberFormat('id-ID').format(value);
      } else {
        this.value = '';
      }
    });
  });
}

/**
 * Generic Confirm Delete Dialog
 */
function confirmDelete(url, message = 'Apakah Anda yakin ingin menghapus data ini?') {
  if (confirm(message)) {
    window.location.href = url;
  }
}
