"""Va al final: registra UN intento fallido (el sistema bloquea la IP tras 5 en 15 minutos)."""
import pytest

from conftest import BASE, iniciar_sesion


@pytest.mark.login_fallido
def test_clave_incorrecta_muestra_error(anonimo):
    iniciar_sesion(anonimo, clave="clave-que-no-existe-123")
    assert "login.php" in anonimo.url
    assert "incorrectos" in anonimo.inner_text(".lv2-alerta--error")
