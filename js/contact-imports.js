document.querySelectorAll('[data-contact-import]').forEach(form => {
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) return;
    const section = form.closest('section');
    const status = section.querySelector('[data-contact-status]');
    status.setAttribute('role', 'status');
    status.textContent = 'Importing contacts…';
    status.hidden = false;
    button.disabled = true;
    try {
      const response = await fetch(form.action, {method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: {'Accept': 'application/json'}});
      const result = await response.json();
      if (!response.ok || result.success !== true) throw new Error(typeof result.error === 'string' ? result.error : 'Contact import could not be completed.');
      if (![result.synced,result.created,result.updated].every(value => Number.isSafeInteger(value) && value >= 0) || result.created + result.updated !== result.synced || !Array.isArray(result.contacts)) throw new Error('The import result could not be confirmed. Reload this page to check saved contacts.');
      const rows = section.querySelector('[data-contact-rows]');
      rows.replaceChildren();
      for (const contact of result.contacts) {
        const row = document.createElement('tr');
        for (const field of ['name','email','phone','company']) {
          const cell = document.createElement('td');
          cell.className = 'p-2 border-b';
          cell.textContent = contact[field] || '—';
          row.appendChild(cell);
        }
        rows.appendChild(row);
      }
      if (!result.contacts.length) {
        const row = document.createElement('tr'), cell = document.createElement('td');
        cell.colSpan = 4; cell.className = 'p-2'; cell.textContent = 'No contacts imported from this account yet.';
        row.appendChild(cell); rows.appendChild(row);
      }
      status.textContent = `${result.synced} contacts imported: ${result.created} added, ${result.updated} updated.`;
    } catch (error) {
      status.setAttribute('role', 'alert');
      status.textContent = error.message || 'Contact import could not be completed. Please retry.';
    } finally {
      button.disabled = false;
    }
  });
});
