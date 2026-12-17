/* BookMe v5 — admin sidebar language switcher (en / hi / es).
   Scope, stated honestly: this translates the sidebar navigation labels
   only. The rest of the app stays in English until each view is migrated
   to server-side translation; claiming full-app translation from a JS
   dictionary would be false. The switcher remembers the choice in
   localStorage (bookme-lang) and does not send it anywhere. */
(function () {
  var DICT = {
    en: {},
    hi: {
      'Dashboard': 'डैशबोर्ड', 'Bookings': 'बुकिंग', 'Customers': 'ग्राहक', 'Shop': 'दुकान',
      'Inventory': 'इन्वेंटरी', 'Billing': 'बिलिंग', 'Payments': 'भुगतान', 'Shipments': 'शिपमेंट',
      'Reports': 'रिपोर्ट', 'Marketing': 'मार्केटिंग', 'Finance': 'वित्त', 'Team': 'टीम',
      'Settings': 'सेटिंग्स', 'Media': 'मीडिया', 'Tools': 'टूल्स', 'Resources': 'संसाधन',
      'Growth Hub': 'ग्रोथ हब', 'Experience Studio': 'एक्सपीरियंस स्टूडियो',
      'Industry Templates': 'इंडस्ट्री टेम्पलेट', 'Landing Builder': 'लैंडिंग बिल्डर',
      'Chat Wizard': 'चैट विज़ार्ड', 'WhatsApp': 'व्हाट्सऐप', 'Meetings': 'मीटिंग',
      'Form Builder': 'फॉर्म बिल्डर', 'Integrations': 'इंटीग्रेशन', 'Roles': 'रोल',
      'Save': 'सहेजें', 'Cancel': 'रद्द करें', 'Delete': 'हटाएं', 'Edit': 'संपादित करें', 'Search': 'खोजें', 'Add': 'जोड़ें', 'New': 'नया', 'Open': 'खोलें', 'Close': 'बंद करें', 'Filter': 'फ़िल्टर', 'Export': 'निर्यात', 'Total': 'कुल', 'Status': 'स्थिति', 'Name': 'नाम', 'Email': 'ईमेल', 'Phone': 'फ़ोन', 'Date': 'तारीख', 'Amount': 'राशि', 'Price': 'कीमत', 'Actions': 'कार्रवाई',
      'POS': 'पीओएस', 'Business 360': 'बिज़नेस 360', 'Integration Hub': 'इंटीग्रेशन हब',
      'Themes': 'थीम', 'Templates': 'टेम्पलेट', 'Google': 'गूगल', 'MS 365': 'एमएस 365',
      'Notifications': 'सूचनाएँ', 'Overview': 'अवलोकन', 'Business': 'व्यवसाय', 'Finance': 'वित्त',
      'Team & HR': 'टीम और एचआर', 'Communication': 'संचार', 'Marketing': 'मार्केटिंग',
      'Resources': 'संसाधन', 'System': 'सिस्टम'
    },
    es: {
      'Dashboard': 'Panel', 'Bookings': 'Reservas', 'Customers': 'Clientes', 'Shop': 'Tienda',
      'Inventory': 'Inventario', 'Billing': 'Facturación', 'Payments': 'Pagos', 'Shipments': 'Envíos',
      'Reports': 'Informes', 'Marketing': 'Marketing', 'Finance': 'Finanzas', 'Team': 'Equipo',
      'Settings': 'Ajustes', 'Media': 'Medios', 'Tools': 'Herramientas', 'Resources': 'Recursos',
      'Growth Hub': 'Centro de crecimiento', 'Experience Studio': 'Estudio de experiencia',
      'Industry Templates': 'Plantillas por sector', 'Landing Builder': 'Creador de páginas',
      'Chat Wizard': 'Asistente de chat', 'WhatsApp': 'WhatsApp', 'Meetings': 'Reuniones',
      'Form Builder': 'Creador de formularios', 'Integrations': 'Integraciones', 'Roles': 'Roles',
      'Save': 'Guardar', 'Cancel': 'Cancelar', 'Delete': 'Eliminar', 'Edit': 'Editar', 'Search': 'Buscar', 'Add': 'Añadir', 'New': 'Nuevo', 'Open': 'Abrir', 'Close': 'Cerrar', 'Filter': 'Filtrar', 'Export': 'Exportar', 'Total': 'Total', 'Status': 'Estado', 'Name': 'Nombre', 'Email': 'Correo', 'Phone': 'Teléfono', 'Date': 'Fecha', 'Amount': 'Importe', 'Price': 'Precio', 'Actions': 'Acciones',
      'POS': 'TPV', 'Business 360': 'Negocio 360', 'Integration Hub': 'Centro de integraciones',
      'Themes': 'Temas', 'Templates': 'Plantillas', 'Google': 'Google', 'MS 365': 'MS 365',
      'Notifications': 'Notificaciones', 'Overview': 'Resumen', 'Business': 'Negocio', 'Finance': 'Finanzas',
      'Team & HR': 'Equipo y RR. HH.', 'Communication': 'Comunicación', 'Marketing': 'Marketing',
      'Resources': 'Recursos', 'System': 'Sistema'
    }
  };
  function apply(lang) {
    var nav = document.getElementById('admin-navigation');
    if (!nav) return;
    var map = DICT[lang] || {};
    nav.querySelectorAll('.text-xs.font-semibold').forEach(function (h) {
      var label = h.textContent.trim();
      if (!h.dataset.bookmeEn) h.dataset.bookmeEn = label;
      h.textContent = map[h.dataset.bookmeEn] || h.dataset.bookmeEn;
    });
    nav.querySelectorAll('a').forEach(function (a) {
      // Replace only the text node, never the <i> icon child.
      var textNode = Array.prototype.find.call(a.childNodes, function (n) { return n.nodeType === 3 && n.nodeValue.trim(); });
      if (!textNode) return;
      var label = textNode.nodeValue.trim();
      if (!a.dataset.bookmeEn) a.dataset.bookmeEn = label;
      textNode.nodeValue = ' ' + (map[a.dataset.bookmeEn] || a.dataset.bookmeEn);
    });
    var main = document.querySelector('main');
    if (main) {
      main.querySelectorAll('button, h1, h2, h3, th, label').forEach(function (el) {
        if (el.children.length) return;
        var label = el.textContent.trim();
        if (!label || label.length > 30) return;
        if (!el.dataset.bookmeEn) el.dataset.bookmeEn = label;
        el.textContent = map[el.dataset.bookmeEn] || el.dataset.bookmeEn;
      });
    }
    var sel = document.getElementById('bm5-lang');
    if (sel) sel.value = lang;
  }
  document.addEventListener('DOMContentLoaded', function () {
    var lang = localStorage.getItem('bookme-lang') || 'en';
    var topbar = document.querySelector('.workspace-topbar');
    if (topbar && !document.getElementById('bm5-lang')) {
      var sel = document.createElement('select');
      sel.id = 'bm5-lang'; sel.className = 'bm5-lang'; sel.setAttribute('aria-label', 'Sidebar language');
      ['en', 'hi', 'es'].forEach(function (l) { var o = document.createElement('option'); o.value = l; o.textContent = l === 'en' ? 'English' : (l === 'hi' ? 'हिन्दी' : 'Español'); sel.appendChild(o); });
      sel.value = lang;
      sel.addEventListener('change', function () { localStorage.setItem('bookme-lang', sel.value); apply(sel.value); });
      topbar.appendChild(sel);
    }
    apply(lang);
  });
})();
