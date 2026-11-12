# Changelog - josracodfee

## 1.0.4
- Licencia: el cartel con el botón «Ya tengo la licencia» sale desde la primera vez que se abre la configuración, y el aviso del back-office explica dónde pulsar.

## 1.0.3
- La licencia la decide el panel del servidor de actualizaciones: si se exige y la tienda no la tiene, el módulo se desactiva solo; al tenerla, o al dejar de exigirse, vuelve a activarse.

## 1.0.2
- Conectado al servidor de actualizaciones de josra: las versiones nuevas se instalan desde la configuración del módulo (y en PS 8.1+ desde el gestor de módulos).

## 1.0.1
- Versión en producción en sevimotor (PS 9.2). Primera subida al repositorio.
- Nota: el correo de nuevo pedido de ps_emailalerts sale con la comisión solo si ps_emailalerts va después de
  josracodfee en el hook actionValidateOrder (Diseño > Posiciones).
