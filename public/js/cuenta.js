// Cambio de contraseña (administrador). La actual solo se pide para la cuenta propia.
const formClave = document.getElementById('form-clave');

formClave.elements.target_usuario.addEventListener('change', (evento) => {
    const propia = evento.target.value === '';
    document.getElementById('campo-actual').hidden = !propia;
    formClave.elements.current_password.required = propia;
    formClave.elements.current_password.value = '';
});
enviarFormulario(formClave, (datos) => ['/password/change', 'POST', datos]);
