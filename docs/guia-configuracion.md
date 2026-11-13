# Empieza a cobrar con tu TPV en 10 minutos

Cobro Redsys conecta tu tienda Craft Commerce con el TPV Virtual que ya te dio tu banco. Tu cliente paga con tarjeta o Bizum en la página segura de Redsys, vuelve a tu tienda y el dinero llega a tu cuenta. Sin cambiar de banco y sin intermediarios.

Esta guía es la misma que verás en el panel de control, en **Cobro Redsys → Configuración**. Allí cada paso se marca solo cuando está hecho.

## Antes de empezar

- Craft CMS 5.6 o posterior y Craft Commerce 5.3 o posterior, con PHP 8.2 o posterior.
- Instala el plugin desde la Plugin Store de Craft, o con Composer:

  ```
  composer require facilo/cobro-redsys
  php craft plugin/install cobro-redsys
  ```

- Crea la pasarela en **Commerce → Ajustes → Pasarelas → Nueva pasarela** y elige **Redsys (tarjeta y Bizum)**.

## 1. Datos de tu TPV

Tu banco te dio tres datos al contratar el TPV Virtual: código de comercio (FUC), terminal y clave secreta. Si no los encuentras, entra en el portal de Redsys (https://canales.redsys.es) con el usuario que te dio el banco, o pídeselos a tu oficina.

| Campo | Qué poner |
|---|---|
| Código de comercio (FUC) | 9 cifras. Está en el email de alta de tu banco o en el portal de Redsys, en Comercio. |
| Terminal | Normalmente 1. |
| Clave secreta de encriptación | La clave de 32 caracteres del portal de Redsys, donde aparece como clave SHA-256 (Administración → Comercio → Ver clave). |

Guarda la clave como variable de entorno y escribe su nombre en el campo, por ejemplo `$REDSYS_KEY`. Así no queda en la configuración del proyecto ni en tu repositorio:

```
# .env
REDSYS_FUC=999008881
REDSYS_TERMINAL=1
REDSYS_KEY=tu-clave-de-32-caracteres
```

¿Aún no tienes los datos? Activa **Usar terminal de pruebas de Redsys** y sigue. Se rellenan los datos públicos de pruebas de Redsys y ningún pago es real.

## 2. Ajustes en el portal de tu banco

En el portal de Redsys, en **Comercio**, activa:

- **Notificación online:** Sí (HTTP).
- **Parámetros en las URLs:** Sí.

No hace falta pegar ninguna URL: la tienda la envía en cada pago. La guía del panel te muestra la dirección a la que Redsys avisará a tu tienda, con un botón para copiarla, y comprueba que se puede abrir desde internet.

Si tu tienda está en `localhost`, en un dominio `.test`, `.local` o `ddev.site`, o detrás de una contraseña del servidor, Redsys no podrá avisarla. Los pagos de prueba funcionan igual, pero se confirman solo cuando el cliente vuelve a la tienda.

## 3. Pago de prueba

Pulsa **Hacer un pago de prueba (1,00 €)** en la guía y paga en la página de Redsys con esta tarjeta de pruebas:

- Tarjeta **4548 8100 0000 0003**, caducidad **12/49**, CVV **123**.

Cuando el aviso firmado de Redsys llega, la guía marca **Pago de prueba recibido ✓** y el pedido queda pagado. Los pagos de prueba llevan la nota "Prueba: no se ha cobrado dinero".

**Modo de pruebas seguro.** Mientras la pasarela esté en pruebas, en tu web en producción solo la ven quienes tengan el permiso "Probar pagos de Redsys". Tus clientes no pueden pagar por error en un TPV de pruebas, y el panel muestra el aviso "Redsys está en modo de pruebas: tus clientes no pueden pagar con él".

## 4. Bizum (Pro)

Bizum no viene activado en el TPV: lo activa tu banco, normalmente gratis y en pocos días. En la guía, pulsa **Copiar email para tu banco**. El texto ya lleva el nombre de tu negocio, tu FUC y tu terminal:

> **Asunto:** Solicitud de activación de Bizum en nuestro TPV Virtual
>
> Hola:
>
> Somos {nombre de tu negocio}, con código de comercio (FUC) {fuc} y terminal {terminal}. Queremos ofrecer Bizum como forma de pago en nuestra tienda online, que usa el TPV Virtual de Redsys por redirección.
>
> ¿Podéis activar Bizum en este terminal y confirmarnos cuándo estará disponible, el límite por operación y la comisión que aplicaréis?
>
> Gracias,
> {tu nombre}

Cuando tu banco te confirme que está activo, marca **Mi banco ya lo ha activado** y pulsa **Añadir Bizum como forma de pago**. Se crea una segunda pasarela con los mismos datos de tu TPV. Pruébala con **Hacer un pago de prueba con Bizum (1,00 €)**:

- Teléfono **700000000**, PIN **1234**, código SMS **123456**.

En Lite, este paso explica que Bizum está en Pro. Puedes probar Pro gratis en tu entorno local.

## 5. Reembolsos (Pro)

Con Pro, reembolsa desde el pedido en Craft, entero o en parte, con tarjeta o Bizum. Haz un reembolso del pago de prueba para comprobarlo. En Lite, reembolsa desde el portal de tu banco.

**Retener y cobrar después (Pro).** En la pasarela, elige **Operación: Retener y cobrar después**. El importe queda retenido en la tarjeta del cliente hasta 30 días. Cóbralo con **Capturar** en el pedido cuando envíes, entero o en parte, o pulsa **Liberar retención** si no lo vas a cobrar.

## 6. Pasar a real

Antes de pulsar **Pasar a real**, la guía comprueba:

- Clave real puesta.
- Entorno: Real.
- Notificación recibida en un pago de prueba.
- Un pago real de 1 € y su reembolso.

Para pasar a real, cambia el entorno a **Real**, desactiva el terminal de pruebas y pon tu clave real. Redsys usa una clave distinta para pruebas y para real: encontrarás las dos en el portal.

## Cuando un pago falla

Cada pago fallido muestra en el pedido el motivo en palabras claras, por ejemplo "Tarjeta caducada" o "Tu TPV no acepta esta moneda", junto al código de Redsys. Tu cliente ve un mensaje amable que no revela datos de su tarjeta y puede intentarlo de nuevo o elegir otra forma de pago. Con Pro, **Copiar enlace de pago** en un pedido fallido te da un enlace para que tu cliente pague ese mismo pedido.

## Permisos

- **Gestionar Cobro Redsys:** ajustes y guía.
- **Probar pagos de Redsys:** ver la pasarela mientras está en pruebas en producción.
- **Ver panel de cobros:** el panel de Pro con lo cobrado, los fallos y los reembolsos.

## Tus datos

Tu tienda nunca ve los datos de la tarjeta: el cliente los escribe solo en la página de Redsys. Cobro Redsys no envía datos a Facilo ni a nadie más que a Redsys. Guarda un registro de cada pago, reembolso y retención, que puedes borrar desde **Utilidades** pasado el plazo que elijas (6 años por defecto, como pide la ley española para los libros contables).

## Ayuda

Escríbenos a support@facilo.es.
