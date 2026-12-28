<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <a href="README.pt-BR.md">Português (Brasil)</a> · <a href="README.es.md">Español</a> · <b>Français</b> · <a href="README.ru.md">Русский</a></p>

# LinkHop · Liens courts, codes QR et statistiques de clics

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="LinkHop · Réducteur de liens HOP" width="100%"></picture></p>

<p align="center"><b>Raccourcissez vos liens, comptez chaque clic, analysez vos visiteurs par pays et appareil, et protégez-les grâce à une détection automatisée des menaces.</b></p>

<p align="center">
  <a href="https://link.hel.ink">link.hel.ink</a> ·
  <a href="#run">Auto-hébergement</a> ·
  <a href="#features">Fonctionnalités</a> ·
  <a href="#faq">FAQ</a> ·
  <a href="#family">Famille HOP</a>
</p>

---

Installez en une commande (il vérifie d’abord votre ordinateur, pose quelques questions et peut aussi installer le hub HOP ID pour vous) :

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/LinkHop/main/install.sh | bash
```

Depuis un clone : `./install.sh` · mise à jour : `./update.sh` · suppression : `./uninstall.sh`. `--yes` prend toutes les valeurs par défaut ; `--help` liste les options.

## Le réducteur de liens HOP

Réducteur de liens avec slugs personnalisés, QR codes, statistiques de clics et vérification des liens. L’adresse IP des visiteurs n’est pas enregistrée avec le clic. Membre de la famille HOP.

<a id="features"></a>

## Fonctionnalités

- **Liens courts**: Un slug choisi ou aléatoire, sur hel.ink/l/{slug}. Aucun compte requis : un lien d’invité reste jusqu’à 30 jours.
- **QR codes**: Un QR code pour chaque lien, en PNG, SVG ou JPG. Vous pouvez changer la destination plus tard, le code imprimé fonctionne toujours.
- **Statistiques de clics**: Voyez d'où viennent les clics : pays (GeoIP), appareil, navigateur, système et site référent. Choisissez 24 heures, 7 ou 30 jours, ou vos propres dates parmi les 30 derniers jours.
- **Vérification automatique des destinations**: Les destinations sont vérifiées par hop/safety et une liste partagée de domaines bloqués, et un lien qui pointe vers un autre lien court est refusé.
- **Réglages de chaque lien**: Dates de début et d’expiration, limite de clics, mot de passe et adresse de secours. Des règles envoient les visiteurs ailleurs selon le pays, la langue, l’appareil ou le navigateur, ou les répartissent entre plusieurs pages.
- **Dossiers et étiquettes**: Rangez vos liens dans des dossiers et ajoutez des tags. Sélectionnez plusieurs liens pour les déplacer dans un dossier, leur ajouter un tag, ou les activer et les désactiver en une fois.
- **Authentification unique HOP ID**: Connectez-vous une fois avec votre HOP ID. Le même compte sert dans toutes les applications HOP.
- **API REST pour développeurs**: Créez, listez, lisez et supprimez des liens avec des jetons à portée limitée. Des webhooks signés préviennent votre serveur quand un lien change.

D’autres fonctions (règles, lien vers les boutiques d’applications, numéros WhatsApp, import CSV, webhooks) sont décrites dans le [README](README.md#features) en anglais.

<a id="run"></a>

## Hébergez votre propre LinkHop

LinkHop s'exécute sur une infrastructure standard moderne PHP et Laravel.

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

## Foire aux questions

**Où sont passées les pages link-in-bio ?**
Les pages bio se créent dans BioHop (bio.hel.ink), une application à part avec le même compte. Leurs liens, hel.ink/b/ et un nom, ne changent pas.

**Puis-je personnaliser l'adresse de mon lien ?**
Oui, avec ou sans compte, tant que le slug est libre et autorisé. Si vous supprimez un lien, son nom vous est réservé pendant 90 jours.

**Comment les statistiques protègent-elles la vie privée ?**
Un clic est enregistré sans l’adresse IP, et ses détails sont supprimés après 30 jours. L’adresse n’est pas envoyée à des services de recherche externes, sauf si le propriétaire du serveur en active un. Sans eux, moins de visites sont reconnues comme VPN ou proxy.

**LinkHop est-il open source ?**
Oui, LinkHop est distribué sous la licence permissive MIT.

**Puis-je raccourcir le lien d'une note NoteHop chiffrée ?**
Non. La clé d'une note chiffrée est la partie de son lien située après le `#`, et un lien court la conserverait sur le serveur ; LinkHop refuse donc ces liens : partagez le lien NoteHop tel quel (son bouton de partage donne déjà une adresse courte).

<a id="family"></a>

## Auto-hébergement

<!-- self-hosting:start -->
Tout ce dont LinkHop a besoin se trouve dans des dépôts publics : aucun dépôt privé, aucun jeton et aucun compte hel.ink. Les détails sont dans le guide de la famille : [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md) (en anglais).

| Élément | Pour LinkHop | Rôle |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | **Obligatoire** : les comptes y sont, dans la même base de données | Comptes et connexion pour toutes les apps |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Installés par `composer install` depuis GitHub public | Code PHP partagé : connexion, interface, sécurité des liens |
| [Imperium](https://github.com/navi-crwn/Imperium) | Facultatif, mais les pages d'administration de LinkHop s'y trouvent | Panneau d'administration de toute la famille ; nécessite le hub |
| Polices et tuiles de la famille | Rien à installer : chargés depuis `hel.ink/hop-assets` | Sans hel.ink : polices système, pas de tuiles flottantes |

- **Ordre d'installation** : d'abord le [hub](https://github.com/navi-crwn/HEL.ink), puis LinkHop. `./install.sh --hub new` installe les deux.
- **Réglages minimaux** : `APP_URL`, `PUBLIC_URL`, `HOP_APP=linkhop`, `HOP_HUB_URL`, `HOP_SSO_SECRET` (celui du hub), `DB_*` (la base de données du hub), `HOP_TRUSTED_HOSTS` (vos noms d'hôte); avec Imperium: `HOP_CONTROL_URL`.
- **À laisser tourner** : `php artisan queue:work` (compte les clics, envoie les e-mails) et `php artisan schedule:work` (supprime les détails des clics après 30 jours et les anciens liens d'invités, refait les contrôles de sécurité, fait la sauvegarde de la nuit). À la place du second, une ligne cron suffit : `* * * * * cd /path/to/LinkHop && php artisan schedule:run`.
- **Seul ou en famille** : LinkHop ne fonctionne pas sans hub. Dans la famille, il partage la base de données et le `HOP_SSO_SECRET` du hub.
- **Sans Imperium** : `/admin` affiche un avis. Gérez les comptes dans les pages d'administration du hub et utilisez l'API signée `/api/hop/*` et les commandes artisan.
<!-- self-hosting:end -->

## La famille HOP

LinkHop fait partie de la famille d'applications web ouvertes HOP.

| Application | Adresse en ligne | Code | Ce qu'elle fait |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | [navi-crwn/HEL.ink](https://github.com/navi-crwn/HEL.ink) | Portail de comptes, connexion HOP ID |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | ce dépôt | Raccourcisseur de liens, codes QR et statistiques |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Pages de liens bio et thèmes |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Hébergement d'images et médias |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Notes privées chiffrées côté client |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Conversion de fichiers dans le navigateur ; rien n'est envoyé |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Créez un QR de paiement et partagez une addition ; rien ne quitte votre navigateur |

<a id="security"></a>

## Aide et support

Vous avez trouvé un bogue ou avez besoin d'aide ? Ouvrez un ticket sur <a href="https://github.com/navi-crwn/LinkHop/issues">GitHub Issues</a>  ou soumettez une pull request.

---

<p align="center"><sub>LinkHop · membre de la famille HOP · <a href="https://link.hel.ink">link.hel.ink</a></sub></p>
