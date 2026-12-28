<p align="center">🌐 <a href="README.md">English</a> · <a href="README.zh-CN.md">简体中文</a> · <a href="README.de.md">Deutsch</a> · <a href="README.id.md">Bahasa Indonesia</a> · <a href="README.ja.md">日本語</a> · <b>Português (Brasil)</b> · <a href="README.es.md">Español</a> · <a href="README.fr.md">Français</a> · <a href="README.ru.md">Русский</a></p>

# LinkHop · Links curtos, códigos QR e análise de cliques

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="MIT license"></a>
  <a href="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml"><img src="https://github.com/navi-crwn/LinkHop/actions/workflows/tests.yml/badge.svg?branch=main" alt="tests workflow"></a>
</p>

<p align="center"><picture><source media="(prefers-color-scheme: dark)" srcset="docs/readme/hero-en-dark.webp"><img src="docs/readme/hero-en-light.webp" alt="LinkHop · Encurtador de Links HOP" width="100%"></picture></p>

<p align="center"><b>Encurte URLs, monitore cliques, analise seus visitantes por país e dispositivo e proteja seu público com verificação automática de ameaças.</b></p>

<p align="center">
  <a href="https://link.hel.ink">link.hel.ink</a> ·
  <a href="#run">Hospede você mesmo</a> ·
  <a href="#features">Recursos</a> ·
  <a href="#faq">FAQ</a> ·
  <a href="#family">Família HOP</a>
</p>

---

Instale com um comando (ele verifica seu computador primeiro, faz poucas perguntas e pode instalar o hub HOP ID para você):

```bash
curl -fsSL https://raw.githubusercontent.com/navi-crwn/LinkHop/main/install.sh | bash
```

A partir de um clone: `./install.sh` · atualizar: `./update.sh` · remover: `./uninstall.sh`. Use `--yes` para aceitar todos os padrões; `--help` lista as opções.

## O encurtador de links HOP

Encurtador de links com slugs personalizados, códigos QR, análise de cliques e verificação de links. O endereço IP dos visitantes não é guardado com o clique. Parte da família HOP.

<a id="features"></a>

## Recursos

- **Links curtos**: Um slug seu ou aleatório, em hel.ink/l/{slug}. Não precisa de conta: um link de convidado fica por até 30 dias.
- **Códigos QR**: Um código QR para cada link, em PNG, SVG ou JPG. Você pode mudar o destino depois, e o código impresso continua funcionando.
- **Análise de cliques**: Veja de onde vêm os cliques: país (GeoIP), aparelho, navegador, sistema operacional e origem. Escolha 24 horas, 7 ou 30 dias, ou suas próprias datas dentro dos últimos 30 dias.
- **Verificação automática dos destinos**: Os destinos são verificados pelo hop/safety e por uma lista compartilhada de domínios bloqueados, e um link que aponta para outro link curto é recusado.
- **Opções do link**: Data de início e de expiração, limite de cliques, senha e endereço alternativo. Regras enviam visitantes a outro endereço por país, idioma, aparelho ou navegador, ou os dividem entre páginas.
- **Pastas e tags**: Organize links em pastas e marque-os com tags. Selecione vários links para movê-los para uma pasta, adicionar uma tag ou ativá-los e desativá-los de uma vez.
- **Login único com HOP ID**: Entre uma vez com seu HOP ID. A mesma conta vale em todos os apps HOP.
- **API REST para desenvolvedores**: Crie, liste, leia e exclua links com tokens por permissões. Webhooks assinados avisam seu servidor quando um link muda.

Outros recursos (regras, link para lojas de apps, números de WhatsApp, importação de CSV, webhooks) estão no [README](README.md#features) em inglês.

<a id="run"></a>

## Execute seu próprio LinkHop

O LinkHop funciona em uma infraestrutura moderna em PHP e Laravel.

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

## Perguntas frequentes

**O que aconteceu com as páginas link-in-bio?**
As páginas bio são feitas no BioHop (bio.hel.ink), um app separado com a mesma conta. Os links delas, hel.ink/b/ e um nome, continuam iguais.

**Posso usar palavras personalizadas nos links?**
Sim, com ou sem conta, desde que o slug esteja livre e seja permitido. Quando você exclui um link, o nome fica reservado para você por 90 dias.

**Como as estatísticas respeitam a privacidade?**
O clique é guardado sem o endereço IP, e os detalhes são excluídos após 30 dias. O endereço não é enviado a serviços de consulta externos, a menos que o dono do servidor ative um. Sem eles, menos visitas são reconhecidas como VPN ou proxy.

**O LinkHop é gratuito e de código aberto?**
Sim, o LinkHop é distribuído sob a permissiva licença MIT.

**Posso encurtar o link de uma nota criptografada do NoteHop?**
Não. A chave de uma nota criptografada é a parte do link depois do `#`, e um link curto a guardaria no servidor, por isso o LinkHop recusa esses links: compartilhe o link do NoteHop do jeito que está (o botão de compartilhar já dá um endereço curto).

<a id="family"></a>

## A família HOP

O LinkHop faz parte da família HOP de aplicativos web abertos e auto-hospedáveis.

| Aplicativo | Endereço ativo | Código | O que faz |
| --- | --- | --- | --- |
| **HOP ID** | `hel.ink` · `hub.hel.ink` | [navi-crwn/HEL.ink](https://github.com/navi-crwn/HEL.ink) | Portal de contas, login HOP ID |
| **LinkHop** | `link.hel.ink` · `hel.ink/l/…` | este repositório | Links curtos, códigos QR e estatísticas |
| **BioHop** | `bio.hel.ink` · `hel.ink/b/…` | [navi-crwn/BioHop](https://github.com/navi-crwn/BioHop) | Páginas de link-in-bio e temas |
| **PixelHop** | `pixel.hel.ink` · `p.hel.ink/…` | [navi-crwn/PixelHop](https://github.com/navi-crwn/PixelHop) | Hospedagem de imagens e mídia |
| **NoteHop** | `note.hel.ink` · `n.hel.ink/…` | [navi-crwn/NoteHop](https://github.com/navi-crwn/NoteHop) | Notas privadas com criptografia no cliente |
| **FileHop** | `file.hel.ink` | [navi-crwn/FileHop](https://github.com/navi-crwn/FileHop) | Converta arquivos no navegador; nada é enviado |
| **PayHop** | `pay.hel.ink` | [navi-crwn/PayHop](https://github.com/navi-crwn/PayHop) | Crie um QR de pagamento e divida a conta; nada sai do seu navegador |

<a id="security"></a>

## Hospedagem própria

<!-- self-hosting:start -->
Tudo o que o LinkHop precisa está em repositórios públicos: nenhum repositório privado, nenhum token e nenhuma conta no hel.ink. Os detalhes estão no guia da família: [docs/self-hosting.md](https://github.com/navi-crwn/HEL.ink/blob/main/docs/self-hosting.md) (em inglês).

| Peça | Para o LinkHop | O que faz |
| --- | --- | --- |
| [HEL.ink](https://github.com/navi-crwn/HEL.ink) (hub, HOP ID) | **Obrigatório**: as contas ficam lá, no mesmo banco de dados | Contas e login para todos os apps |
| [hop/auth](https://github.com/navi-crwn/hop-auth), [hop/ui](https://github.com/navi-crwn/hop-ui), [hop/safety](https://github.com/navi-crwn/hop-safety) | Instalados pelo `composer install` a partir do GitHub público | Código PHP compartilhado: login, interface, segurança de links |
| [Imperium](https://github.com/navi-crwn/Imperium) | Opcional, mas as páginas de administração do LinkHop ficam lá | Painel de administração de toda a família; precisa do hub |
| Fontes e blocos da família | Nada a instalar: carregados de `hel.ink/hop-assets` | Sem hel.ink: fontes do sistema, sem blocos flutuantes |

- **Ordem de instalação**: primeiro o [hub](https://github.com/navi-crwn/HEL.ink), depois o LinkHop. `./install.sh --hub new` instala os dois.
- **Configuração mínima**: `APP_URL`, `PUBLIC_URL`, `HOP_APP=linkhop`, `HOP_HUB_URL`, `HOP_SSO_SECRET` (o mesmo do hub), `DB_*` (o banco de dados do hub), `HOP_TRUSTED_HOSTS` (seus nomes de host); com o Imperium: `HOP_CONTROL_URL`.
- **Deixe rodando**: `php artisan queue:work` (conta os cliques e envia os e-mails) e `php artisan schedule:work` (apaga os detalhes dos cliques depois de 30 dias e os links de visitantes antigos, repete as verificações de segurança e faz o backup de toda noite). No lugar do segundo, você pode usar o cron: `* * * * * cd /path/to/LinkHop && php artisan schedule:run`.
- **Sozinho ou na família**: o LinkHop não funciona sem um hub. Na família, ele compartilha o banco de dados e o `HOP_SSO_SECRET` do hub.
- **Sem o Imperium**: `/admin` mostra um aviso. Gerencie as contas nas páginas de administração do próprio hub e use a API assinada `/api/hop/*` e os comandos artisan.
<!-- self-hosting:end -->

## Ajuda e suporte

Encontrou um problema ou precisa de ajuda? Abra uma issue no <a href="https://github.com/navi-crwn/LinkHop/issues">GitHub Issues</a>  ou envie uma pull request.

---

<p align="center"><sub>LinkHop · parte da família HOP · <a href="https://link.hel.ink">link.hel.ink</a></sub></p>
