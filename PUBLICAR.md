# Guia de Publicação Manual — Bingando (Beta)

**Endereço de destino:** `https://bingo.webexpresso.com.br/`  
**Pacote:** `Bingando_Beta_FTP.zip`

> **REGRAS DE SEGURANÇA ANTES DE COMEÇAR**
> - **NUNCA** envie o arquivo `Bingando_Beta_FTP.zip` inteiro para o servidor público. Descompacte no seu computador primeiro.
> - **NUNCA** envie `ENVIAR_PARA_PASTA_PRIVADA/` nem `BANCO_NAO_ENVIAR_PARA_WEB/` para dentro de `public_html/` ou de qualquer pasta acessível pela web.
> - **NÃO mexa na raiz do site principal (`webexpresso.com.br`)** nem em outros projetos da hospedagem.
> - Se já houver qualquer arquivo na pasta do subdomínio `bingo.webexpresso.com.br`, **faça backup completo antes de substituir**.

---

## Conteúdo do pacote `Bingando_Beta_FTP.zip`

1. **`ENVIAR_PARA_RAIZ_DO_SUBDOMINIO/`** — Arquivos públicos (`index.php`, `sala.php`, `local.php`, `acompanhar.php`, `api.php`, `pdf.php`, `_bootstrap.php`, `_brand.php`, `.htaccess`, `manifest.webmanifest`, `sw.js`, `assets/` e `img/`).
2. **`ENVIAR_PARA_PASTA_PRIVADA/`** — Código privado (`src/`, biblioteca `lib/fpdf/`, `config/config.example.php` e `config/gambare.php`). Vai para uma pasta **`bingo-app/` fora de `public_html/`**.
3. **`BANCO_NAO_ENVIAR_PARA_WEB/`** — Scripts SQL para importar **apenas pelo phpMyAdmin** (`01_schema_instalacao_nova.sql` e `02_migracao_001_add_prizes.sql`). Não contém dados locais nem registros reais.
4. **`PUBLICAR.md`** — Este guia passo a passo.

---

## Passo 1 — Confirmar a pasta do subdomínio e ativar HTTPS no painel

1. Acesse o painel da hospedagem (**hPanel** da Hostinger) e selecione o plano de `webexpresso.com.br`.
2. Vá em **Domínios → Subdomínios** e confirme se o subdomínio **`bingo.webexpresso.com.br`** já existe e **qual é a pasta raiz física** dele. Os dois padrões mais comuns são:
   - **Modelo A (subpasta dentro de `public_html`):**  
     `/home/SEU_USUARIO_CPANEL/domains/webexpresso.com.br/public_html/bingo/`
   - **Modelo B (pasta própria do subdomínio):**  
     `/home/SEU_USUARIO_CPANEL/domains/bingo.webexpresso.com.br/public_html/`
3. Se já existir algum conteúdo nessa pasta do subdomínio, abra o **Gerenciador de Arquivos**, compacte todo o conteúdo atual em um backup local (baixe para o seu computador e apague o arquivo de backup do servidor) antes de enviar a beta.
4. Em **Segurança → SSL**, confirme que o certificado **HTTPS** está ativo para `bingo.webexpresso.com.br` e ative **Forçar HTTPS**.
   - O HTTPS é obrigatório para cookies seguros de sessão e para o funcionamento do **modo offline instalável (PWA / Service Worker)**.

---

## Passo 2 — Verificar a versão do PHP e as extensões exigidas

1. No painel, acesse **Avançado → Configuração PHP**.
2. Confirme que a versão ativa é **PHP 8.1, 8.2 ou 8.3** (testado em PHP 8.3).
3. Na aba **Extensões PHP**, confirme que estão ativadas:
   - `pdo_mysql` (conexão PDO com MySQL/MariaDB)
   - `mbstring` (manipulação UTF-8 em português)
   - `openssl` (chaves privadas criptográficas)
   - `iconv` (codificação de acentos no PDF)
   - `gd` (inserção proporcional da logo PNG da Gambare nos PDFs)

---

## Passo 3 — Criar banco MySQL/MariaDB exclusivo da beta e importar o esquema

1. No painel, acesse **Bancos de Dados → Gerenciamento**.
2. Crie um **banco de dados novo e exclusivo** para esta versão beta e um **usuário exclusivo** com senha forte própria (não reutilize banco ou usuário do site principal):
   - Nome do banco: ex. `uXXXXX_bingo_beta`
   - Usuário exclusivo: ex. `uXXXXX_bingobeta`
   - Senha: gere uma senha longa exclusiva e guarde em um cofre de senhas
   - Anote o **Host** exibido no painel (normalmente `localhost` ou `127.0.0.1`) e a **Porta** (`3306`).
3. Clique em **Entrar no phpMyAdmin** ao lado do banco recém-criado.
4. No phpMyAdmin:
   - Clique no nome do banco da beta na barra lateral esquerda.
   - Abra a aba **Importar**.
   - Selecione **`BANCO_NAO_ENVIAR_PARA_WEB/01_schema_instalacao_nova.sql`** do pacote descompactado no seu computador.
   - Clique em **Executar** / **Importar**.
5. Confirme na lista de tabelas que foram criadas exatamente **5 tabelas InnoDB (`utf8mb4_unicode_ci`)**:
   - `rooms`
   - `room_prizes`
   - `drawn_balls`
   - `cards`
   - `card_verifications`

> **Sobre `02_migracao_001_add_prizes.sql`:** em uma **instalação nova**, você **NÃO** precisa executar esse arquivo (o `01_schema_instalacao_nova.sql` já cria a estrutura completa). A migração serve apenas caso precise atualizar no futuro um banco criado com uma versão antiga sem a tabela `room_prizes`.

---

## Passo 4 — Enviar a pasta privada PRIMEIRO (fora de qualquer raiz pública)

Envie **primeiro a parte privada**, antes dos arquivos públicos, para o site não ficar temporariamente sem `src/` ou `config.php`.

1. Crie a pasta **`bingo-app`** **FORA de `public_html/`**:
   - Se o subdomínio usa o **Modelo A** (`.../domains/webexpresso.com.br/public_html/bingo/`):  
     crie **`.../domains/webexpresso.com.br/bingo-app/`** (um nível **acima** de `public_html/`, nunca dentro de `public_html/`).
   - Se o subdomínio usa o **Modelo B** (`.../domains/bingo.webexpresso.com.br/public_html/`):  
     crie **`.../domains/bingo.webexpresso.com.br/bingo-app/`**.
2. **Atenção se usar FTP:** se sua conta FTP estiver presa à pasta pública e não conseguir subir acima de `public_html/`, **NÃO coloque os arquivos privados dentro da pasta pública como atalho**. Em vez disso, faça o envio da pasta `bingo-app/` usando o **Gerenciador de Arquivos do hPanel** ou uma conta **SFTP/SSH** autorizada com acesso à pasta do domínio.
3. Envie todo o **conteúdo** de `ENVIAR_PARA_PASTA_PRIVADA/` para dentro de `bingo-app/`, ficando assim:
   ```text
   bingo-app/
   ├── config/
   │   ├── config.example.php
   │   └── gambare.php
   ├── lib/
   │   └── fpdf/
   └── src/
   ```
4. **Como o `_bootstrap.php` (e `local.php`) encontram a pasta privada:**
   - Ambos procuram automaticamente em `../bingo-app` (Modelo B) e `../../bingo-app` (Modelo A).
   - Se no seu servidor a pasta privada precisar ficar em outro nome ou caminho absoluto (sempre fora de `public_html/`), edite `public/_bootstrap.php` e `public/local.php` adicionando o caminho absoluto no início do array `$candidates` (ou defina a variável de ambiente `BINGO_PRIVATE_DIR`).

---

## Passo 5 — Criar `config.php` no servidor (com `debug => false`)

1. No Gerenciador de Arquivos (ou via SFTP), entre em `bingo-app/config/`.
2. Copie `config.example.php` para **`config.php`** (na mesma pasta privada `bingo-app/config/`).
3. Edite `bingo-app/config/config.php` preenchendo os dados reais do **Passo 3**:
   - `'host'` → host informado pelo painel (ex.: `'localhost'`)
   - `'port'` → `3306`
   - `'database'` → nome do banco exclusivo da beta
   - `'username'` → usuário exclusivo do banco da beta
   - `'password'` → senha forte do usuário exclusivo
   - `'base_url'` → mantenha **`'https://bingo.webexpresso.com.br'`** (sem barra no final; usada nos links de recuperação e de acompanhamento dos jogadores)
   - `'debug'` → mantenha **`false`**
   - `'instagram' => ['enabled' => false, ...]` → mantenha desativado até autorizar a conta oficial (o card fixo da Gambare e o bingo funcionam normalmente sem a API do Instagram)
4. Salve o arquivo. (Opcional: após confirmar que tudo funciona, remova `bingo-app/config/config.example.php` do servidor.)

---

## Passo 6 — Enviar os arquivos públicos para a raiz do subdomínio

1. Abra a pasta raiz do subdomínio confirmada no Passo 1 (ex.: `.../public_html/bingo/` ou `.../bingo.webexpresso.com.br/public_html/`).
2. Envie **somente o conteúdo interno** de `ENVIAR_PARA_RAIZ_DO_SUBDOMINIO/` diretamente para dentro dessa raiz:
   - `index.php` deve ficar **diretamente na raiz do subdomínio** (nunca dentro de uma subpasta `public/` ou `ENVIAR_PARA_RAIZ_DO_SUBDOMINIO/`).
   - Confirme que o arquivo oculto **`.htaccess`** também foi transferido (no FileZilla/FTP, habilite *Servidor → Forçar exibição de arquivos ocultos*).
   - Estrutura esperada na raiz do subdomínio:
     ```text
     (raiz de bingo.webexpresso.com.br)/
     ├── .htaccess
     ├── _bootstrap.php
     ├── _brand.php
     ├── index.php
     ├── sala.php
     ├── local.php
     ├── acompanhar.php
     ├── api.php
     ├── pdf.php
     ├── manifest.webmanifest
     ├── sw.js
     ├── assets/
     └── img/
     ```

---

## Passo 7 — Checklist de verificação pós-publicação

### 7.1 Segurança (obrigatório conferir primeiro)
Abra no navegador e confirme que **TODAS** retornam **403 Proibido** ou **404 Não encontrado** (nunca exibem texto, PHP ou download):
- [ ] `https://bingo.webexpresso.com.br/config/config.php`
- [ ] `https://bingo.webexpresso.com.br/config/config.example.php`
- [ ] `https://bingo.webexpresso.com.br/_bootstrap.php`
- [ ] `https://bingo.webexpresso.com.br/_brand.php`
- [ ] `https://bingo.webexpresso.com.br/01_schema_instalacao_nova.sql`
- [ ] `https://bingo.webexpresso.com.br/bingo-app/config/config.php`
- [ ] `https://bingo.webexpresso.com.br/img/` (listagem de diretório bloqueada por `Options -Indexes`)

### 7.2 Fluxo online, links e PDF em HTTPS
- [ ] Abrir `https://bingo.webexpresso.com.br/` no celular e no computador: confirmar HTTPS (cadeado), imagem de abertura inteira sem cortar família/logo/QR, botão **“Entrar no jogo”** visível, card fixo **“Serviços da Gambare”** com botões clicáveis (Portfólio, WhatsApp e Instagram).
- [ ] Clicar em **“Entrar no jogo”** → **“Jogar com internet”** → configurar 3 a 5 prêmios fora de ordem alfabética (misturando Quina e Cartela cheia).
- [ ] Gerar **10 cartelas**, baixar o PDF e conferir: **3 folhas A4 (4 + 4 + 2)**, linhas de corte, centro livre com logo da Gambare e seção **“Premiação”** na ordem exata cadastrada.
- [ ] Abrir **“Links opcionais”** e confirmar que os links começam com **`https://bingo.webexpresso.com.br/`**:
  - Abrir o **Link dos jogadores** em outro aparelho ou aba anônima e confirmar acompanhamento ao vivo somente leitura.
  - Testar o **Link privado de recuperação** (ou chave privada) em uma nova aba anônima e confirmar restauração exata da partida.
- [ ] Sortear bolas, avançar de prêmio e confirmar que o histórico e ganhadores do prêmio anterior permanecem salvos.

### 7.3 Teste pós-publicação do modo offline (PWA em HTTPS)
1. Com internet ligada, abra `https://bingo.webexpresso.com.br/` no **Chrome (Android)** ou **Safari (iPhone)**.
2. Aguarde o selo no topo mudar para **“Pronto para jogar sem internet”**.
3. Instale o aplicativo:
   - **Android (Chrome):** toque em **Instalar aplicativo** (ou menu `⋮ → Instalar aplicativo`).
   - **iPhone (Safari):** toque em **Compartilhar ↑ → Adicionar à Tela de Início → Adicionar**.
4. Ative o **modo avião** no celular (Wi-Fi e dados móveis desligados).
5. Feche o navegador e **reabra o Bingando pelo ícone** na tela inicial.
6. Confirme:
   - [ ] Todas as imagens das telas aparecem normalmente sem internet.
   - [ ] Escolher **“Jogar sem internet”**, configurar prêmios, gerar **10 cartelas** e baixar o **PDF offline** (3 folhas A4 4+4+2 com “Premiação”).
   - [ ] Sortear bolas, conferir uma cartela pelo código, fechar o aplicativo e reabrir pelo ícone confirmando que volta na bola e no prêmio exatos.

---

## Passo 8 — Como voltar atrás (Rollback)

1. **Se havia uma versão anterior no subdomínio:**
   - Remova os arquivos enviados para a raiz do subdomínio e restaure o backup salvo no Passo 1.
2. **Se esta é a primeira instalação no subdomínio e deseja desativar a beta:**
   - Exclua os arquivos **apenas** da pasta raiz do subdomínio `bingo.webexpresso.com.br` (sem tocar em `public_html/` do site principal).
   - Exclua a pasta privada `bingo-app/`.
   - No hPanel (**Bancos de Dados → Gerenciamento**), exclua o banco exclusivo da beta (e o usuário exclusivo), se não for mais utilizá-lo.
3. Nenhuma dessas ações afeta `webexpresso.com.br` nem outros bancos de dados da conta.
