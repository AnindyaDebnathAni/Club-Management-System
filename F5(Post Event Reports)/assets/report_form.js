(function () {
  const fileInput = document.getElementById('attachments');
  const fileListEl = document.getElementById('selectedFileList');
  const alertEl = document.getElementById('fileClientAlert');

  if (!fileInput || !fileListEl) return;

  const MAX_BYTES = 5 * 1024 * 1024;
  const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
  let queuedFiles = [];

  function showAlert(msg) {
    if (!alertEl) return;
    if (!msg) {
      alertEl.style.display = 'none';
      alertEl.textContent = '';
    } else {
      alertEl.style.display = 'block';
      alertEl.textContent = msg;
    }
  }

  function formatBytes(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return bytes + ' B';
  }

  function syncInputFiles() {
    if (typeof DataTransfer === 'undefined') return;
    const dt = new DataTransfer();
    queuedFiles.forEach((f) => dt.items.add(f));
    fileInput.files = dt.files;
  }

  function renderSelectedFiles() {
    fileListEl.innerHTML = '';
    queuedFiles.forEach((file, idx) => {
      const li = document.createElement('li');
      li.className = 'file-item';

      const info = document.createElement('div');
      const nameEl = document.createElement('strong');
      nameEl.textContent = file.name;
      const sizeEl = document.createElement('small');
      sizeEl.className = 'muted';
      sizeEl.textContent = ' (' + formatBytes(file.size) + ')';
      info.appendChild(nameEl);
      info.appendChild(sizeEl);

      const removeBtn = document.createElement('button');
      removeBtn.type = 'button';
      removeBtn.className = 'btn btn-sm';
      removeBtn.textContent = 'Remove';
      removeBtn.addEventListener('click', () => {
        queuedFiles.splice(idx, 1);
        syncInputFiles();
        renderSelectedFiles();
        showAlert('');
      });

      li.appendChild(info);
      li.appendChild(removeBtn);
      fileListEl.appendChild(li);
    });
  }

  fileInput.addEventListener('change', () => {
    const incoming = Array.from(fileInput.files || []);
    const warnings = [];

    incoming.forEach((file) => {
      const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
      if (!ALLOWED_EXTENSIONS.includes(ext)) {
        warnings.push(`${file.name}: only JPG, PNG, WebP, or PDF files are allowed.`);
        return;
      }
      if (file.size > MAX_BYTES) {
        warnings.push(`${file.name}: exceeds the 5 MB file size limit.`);
        return;
      }
      const alreadyAdded = queuedFiles.some((q) => q.name === file.name && q.size === file.size);
      if (!alreadyAdded) {
        queuedFiles.push(file);
      }
    });

    syncInputFiles();
    renderSelectedFiles();
    showAlert(warnings.join(' '));
  });
})();
