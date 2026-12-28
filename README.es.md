<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <b>Español</b> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# LinkHop · Enlaces cortos, códigos QR y analítica de clics

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="LinkHop · Acortador de enlaces HOP" width="100%"></picture></p>

<p align="center"><b>Acorta enlaces, cuenta cada clic, analiza a tus visitantes por país y dispositivo, y protégelos con detección automática de amenazas.</b></p>

<p align="center">
  <a href="https://link.hel.ink">link.hel.ink</a> ·
  <a href="#run">Instálalo tú mismo</a> ·
  <a href="#features">Características</a> ·
  <a href="#faq">Preguntas frecuentes</a> ·
  <a href="#family">Familia HOP</a>
</p>

---

Instala con un solo comando (primero revisa tu equipo, hace unas pocas preguntas y puede instalar el hub HOP ID por ti):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/LinkHop/main/install.sh | bash
```

Desde un clon: `./install.sh` · actualizar: `./update.sh` · quitar: `./uninstall.sh`. Con `--yes` se usan todos los valores por defecto; `--help` lista las opciones.

## El acortador de HOP

Acortador de enlaces con slugs personalizados, códigos QR, analítica de clics y comprobación de enlaces. La dirección IP de los visitantes no se guarda con el clic. Parte de la familia HOP.

<a id="features"></a>

## Características

- **Enlaces cortos**: Un slug propio o aleatorio, en hel.ink/l/{slug}. No hace falta cuenta: un enlace de invitado dura hasta 30 días.
- **Códigos QR**: Un código QR para cada enlace, en PNG, SVG o JPG. Puedes cambiar el destino después y el código impreso sigue funcionando.
- **Analítica de clics**: Mira de dónde vienen los clics: país (GeoIP), dispositivo, navegador, sistema operativo y origen. Elige 24 horas, 7 o 30 días, o tus propias fechas dentro de los últimos 30 días.
- **Revisión automática de los destinos**: Los destinos se revisan con hop/safety y una lista compartida de dominios bloqueados, y se rechaza un enlace que apunta a otro enlace corto.
- **Opciones de cada enlace**: Fecha de inicio y de caducidad, límite de clics, contraseña y dirección alternativa. Las reglas llevan a los visitantes a otra dirección según país, idioma, dispositivo o navegador, o los reparten entre varias páginas.
- **Carpetas y etiquetas**: Ordena los enlaces en carpetas y ponles etiquetas. Selecciona varios enlaces para moverlos a una carpeta, etiquetarlos o activarlos y desactivarlos de una vez.
- **Inicio de sesión con HOP ID**: Inicia sesión una vez con tu HOP ID. La misma cuenta sirve en todas las apps HOP.
- **API REST para desarrolladores**: Crea, lista, lee y elimina enlaces con tokens por permisos. Los webhooks firmados avisan a tu servidor cuando cambia un enlace.

Más funciones (reglas, enlace a tiendas de apps, números de WhatsApp, importación CSV, webhooks) en el [README](README.md#features) en inglés.

<a id="run"></a>

## Instala tu propio LinkHop

LinkHop se ejecuta sobre una infraestructura moderna de PHP y Laravel.

```bash
git clone https://github.com/navi-crwn/LinkHop.git
cd LinkHop
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
npm install && npm run build
php artisan serve
```

<a id="faq"></a>

## Preguntas frecuentes

**¿Qué pasó con las páginas link-in-bio?**
Las páginas bio se crean en BioHop (bio.hel.ink), una app aparte con la misma cuenta. Sus enlaces, hel.ink/b/ y un nombre, siguen igual.

**¿Puedo usar slugs personalizados?**
Sí, con o sin cuenta, siempre que el slug esté libre y permitido. Si eliminas un enlace, su nombre se reserva para ti durante 90 días.

**¿Cómo se protege la privacidad en las estadísticas?**
El clic se guarda sin la dirección IP y sus detalles se borran después de 30 días. La dirección no se envía a servicios de consulta externos, salvo que el dueño del servidor active alguno. Sin ellos se reconocen menos visitas como VPN o proxy.

**¿Es LinkHop gratuito y de código abierto?**
Sí, LinkHop se distribuye bajo la licencia permisiva MIT.

**¿Puedo acortar el enlace de una nota cifrada de NoteHop?**
No. La clave de una nota cifrada es la parte de su enlace que va después del `#`, y un enlace corto la guardaría en el servidor, así que LinkHop rechaza estos enlaces: comparte el enlace de NoteHop tal como está (su botón de compartir ya da una dirección corta).

<a id="family"></a>

## Autoalojamiento

<!-- self-hosting:start -->
Todo lo que LinkHop necesita está en repositorios públicos: ningún repositorio privado, ningún token y ninguna cuenta en hel.ink. Los detalles están en la guía de la familia: [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md) (en inglés).

| Pieza | Para LinkHop | Qué hace |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | **Obligatorio**: las cuentas están allí, en la misma base de datos | Cuentas e inicio de sesión para todas las apps |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Los instala `composer install` desde GitHub público | Código PHP compartido: inicio de sesión, interfaz, seguridad de enlaces |
| [Imperium](https://github.com/navi-crwn/Imperium) | Opcional, pero las páginas de administración de LinkHop están allí | Panel de administración de toda la familia; necesita el hub |
| Fuentes y mosaicos de la familia | Nada que instalar: se cargan desde `hel.ink/hop-assets` | Sin hel.ink: fuentes del sistema, sin mosaicos flotantes |

- **Orden de instalación**: primero el [hub](https://github.com/navi-crwn/HEL.ink), luego LinkHop. `./install.sh --hub new` instala ambos.
- **Ajustes mínimos**: `APP_URL`, `PUBLIC_URL`, `HOP_APP=linkhop`, `HOP_HUB_URL`, `HOP_SSO_SECRET` (el del hub), `DB_*` (la base de datos del hub), `HOP_TRUSTED_HOSTS` (tus nombres de host); con Imperium: `HOP_CONTROL_URL`.
- **Déjalos en marcha**: `php artisan queue:work` (cuenta los clics y envía los correos) y `php artisan schedule:work` (borra los detalles de los clics a los 30 días y los enlaces de invitado antiguos, repite las comprobaciones de seguridad y hace la copia de cada noche). En lugar del segundo puedes usar cron: `* * * * * cd /path/to/LinkHop && php artisan schedule:run`.
- **Solo o en la familia**: LinkHop no funciona sin un hub. En la familia comparte la base de datos y el `HOP_SSO_SECRET` del hub.
- **Sin Imperium**: `/admin` muestra un aviso. Gestiona las cuentas en las páginas de administración del propio hub y usa la API firmada `/api/hop/*` y los comandos artisan.
<!-- self-hosting:end -->

## La familia HOP

LinkHop forma parte de la familia de herramientas web abiertas HOP.

| Aplicación | Dirección en vivo | Código | Qué hace |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | [navi-crwn/HEL.ink](https://github.com/navi-crwn/HEL.ink) | Portal de cuentas, acceso HOP ID |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | este repositorio | Enlaces cortos, códigos QR y analítica |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Páginas de link-in-bio y temas |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Alojamiento de imágenes y archivos |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Notas privadas con cifrado en el cliente |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Conversión de archivos en el navegador; no se sube nada |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Crea un QR de pago y divide una cuenta; nada sale de tu navegador |

<a id="security"></a>

## Ayuda y soporte

¿Encontraste un error o necesitas ayuda? Abre una incidencia en <a href="https://github.com/navi-crwn/LinkHop/issues">GitHub Issues</a>  o envía un pull request.

---

<p align="center"><sub>LinkHop · parte de la familia HOP · <a href="https://link.hel.ink">link.hel.ink</a></sub></p>
