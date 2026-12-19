# Publicação na KingHost — Bingando (Versão de Teste)

**Destino:** `https://bingo.webexpresso.com.br/`

> **Regra principal de segurança**
> - **Somente o conteúdo interno de `public/`** vai para a raiz pública do subdomínio `bingo.webexpresso.com.br` (`index.php` direto na raiz, sem subpasta `public/`).
> - **Configuração (`config/`), código interno (`src/`, `lib/`) e arquivos SQL (`database/`) ficam FORA da área pública (`www/`).** Nunca envie `config.php`, `.env` ou `.sql` para a pasta pública.
> - Não altere a raiz do site principal (`webexpresso.com.br`). Se já houver arquivos no subdomínio, faça backup antes.

---

## 1. Painel KingHost — Subdomínio, HTTPS e PHP

1. No **Painel de Controle KingHost**, confira em **Subdomínios** a pasta física de `bingo.webexpresso.com.br` (normalmente `/home/SEU_USUARIO/www/bingo/` ou pasta própria do subdomínio).
2. Ative o **Certificado SSL (Let's Encrypt)** e **Forçar HTTPS** para `bingo.webexpresso.com.br` (necessário para sessão segura e modo offline PWA).
3. Em **Configuração PHP**, confirme **PHP 8.1, 8.2 ou 8.3** com as extensões ativas: `pdo_mysql`, `mbstring`, `openssl`, `iconv` e `gd`.

---

## 2. Banco de Dados MySQL/MariaDB (somente pelo phpMyAdmin)

1. No Painel KingHost, crie um **banco exclusivo para a versão de teste** com usuário e senha fortes exclusivos. Anote o **Servidor/Host MySQL** exibido no painel (ex.: `mysql.webexpresso.com.br`), a porta (`3306`), o nome do banco e o usuário.
2. Abra o **phpMyAdmin**, selecione o banco recém-criado e importe **`database/schema.sql`**.
3. Confirme a criação das 5 tabelas InnoDB (`utf8mb4`): `rooms`, `room_prizes`, `drawn_balls`, `cards` e `card_verifications`.
   *(Em instalação nova, não é necessário rodar `database/migrations/001_add_prizes.sql`; ele serve apenas para atualizar bancos antigos.)*

---

## 3. Pasta Privada (enviar primeiro, fora de `www/`)

1. Crie a pasta **`bingo-app/` fora da área pública** (ex.: `/home/SEU_USUARIO/bingo-app/`, um nível acima de `www/`).
   - Se a conta FTP só enxergar `www/`, use o **Gerenciador de Arquivos do Painel KingHost** ou SFTP/SSH autorizado — nunca coloque arquivos privados dentro da pasta pública.
2. Envie para dentro de `bingo-app/`:
   - `src/`
   - `lib/fpdf/`
   - `config/config.example.php` e `config/gambare.php`
3. Dentro de `bingo-app/config/`, copie `config.example.php` para **`config.php`** e preencha apenas no servidor:
   - `host`, `port`, `database`, `username` e `password` do banco exclusivo da beta
   - `'base_url' => 'https://bingo.webexpresso.com.br'`
   - `'debug' => false`
   - `'instagram' => ['enabled' => false, ...]` *(o card fixo da Gambare funciona sem a API)*
4. Os arquivos `public/_bootstrap.php` e `public/local.php` detectam `../bingo-app` e `../../bingo-app` automaticamente (ou a variável de ambiente `BINGO_PRIVATE_DIR`).

---

## 4. Pasta Pública (`bingo.webexpresso.com.br`)

1. Envie **apenas o conteúdo de `public/`** para a raiz física do subdomínio (incluindo o arquivo oculto `.htaccess`, `index.php`, `sala.php`, `local.php`, `acompanhar.php`, `api.php`, `pdf.php`, `_bootstrap.php`, `_brand.php`, `manifest.webmanifest`, `sw.js`, `assets/` e `img/`).
2. Não suba `database/`, `src/`, `config/` nem arquivos `.zip`/`.rar` para a pasta pública.

---

## 5. Verificação Pós-Publicação

1. **Segurança (devem retornar 403 ou 404):**
   - `https://bingo.webexpresso.com.br/config/config.php`
   - `https://bingo.webexpresso.com.br/_bootstrap.php`
   - `https://bingo.webexpresso.com.br/_brand.php`
   - `https://bingo.webexpresso.com.br/schema.sql`
   - `https://bingo.webexpresso.com.br/img/` (sem listagem de diretório)
2. **Fluxo online e PDF:** abrir `https://bingo.webexpresso.com.br/` no celular, criar sala com prêmios, gerar 10 cartelas (3 folhas A4, 4+4+2, com “Premiação” na ordem exata e logo da Gambare), testar link de acompanhamento e recuperação privada.
3. **PWA offline em HTTPS:** aguardar **“Pronto para jogar sem internet”**, instalar no Android (Chrome) ou iPhone (Safari), ativar **modo avião**, reabrir pelo ícone, sortear e gerar PDF offline.
