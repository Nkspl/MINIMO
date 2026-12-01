function toggleSidebar() {
  const menu = document.getElementById('sidebar');
  const cerrado = menu.classList.toggle('collapsed');
  document.getElementById('menu-btn').setAttribute('aria-expanded', String(!cerrado));
}

document.addEventListener('DOMContentLoaded', () => {
  for (const form of document.querySelectorAll('form[enctype="multipart/form-data"]')) {
    form.addEventListener('formdata', event => {
      const archivos = Array.from(form.querySelectorAll('input[type="file"]'));
      const total = archivos.reduce((suma, campo) => suma + campo.files.length, 0);
      event.formData.set('total_adjuntos', String(total));
    });
  }

  for (const galeria of document.querySelectorAll('[data-galeria]')) {
    const imagenes = galeria.querySelectorAll('img');
    let actual = 0;
    for (const boton of galeria.querySelectorAll('[data-paso]')) {
      boton.addEventListener('click', () => {
        imagenes[actual].hidden = true;
        actual = (actual + Number(boton.dataset.paso) + imagenes.length) % imagenes.length;
        imagenes[actual].hidden = false;
      });
    }
  }
});
