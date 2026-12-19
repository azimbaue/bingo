# Bingo Recreativo — 75 Bolas (PHP 8 + MySQL/MariaDB)

Aplicativo web de bingo recreativo em português do Brasil, feito com **PHP 8.x (PDO)**, **MySQL/MariaDB (InnoDB)** e **HTML, CSS e JavaScript simples** — pronto para rodar localmente no Windows ou em hospedagem compartilhada como a **Hostinger**, sem Node.js e sem processos permanentes em segundo plano.

> **Uso recreativo:** esta versão não possui apostas, pagamentos nem cadastro de jogadores.

---

## Principais recursos

- **Fluxo guiado em 6 etapas (fácil para iniciantes):** Abertura (`Bingando – Diversão em família`) → Escolha do modo (“Jogar com internet” ou “Jogar sem internet”) → Configuração do bingo (título, quantidade de prêmios e regra individual de cada prêmio) → Cartelas → Sorteio → Links opcionais / Backup.
- **Vários prêmios independentes com as mesmas cartelas:** o organizador configura de 1 a 20 prêmios (cada um com sua descrição e escolha obrigatória entre **Quina** ou **Cartela cheia**, sem pré-seleção). Ao avançar para o próximo prêmio, apenas o quadro e as bolas são reiniciados; o histórico e os ganhadores de todos os prêmios anteriores permanecem salvos até o resumo final.
- **Formato 75 bolas (B-I-N-G-O 5×5):** centro livre já contado como marcado.
- **Modalidade obrigatória e cartelas antes da 1ª bola (sem opção pré-selecionada):** o organizador escolhe **Quina** (horizontal, vertical e/ou as duas diagonais principais) ou **Cartela cheia** (todos os 24 números + centro livre) e gera pelo menos uma cartela antes de iniciar. O primeiro sorteio fica bloqueado até esses requisitos serem cumpridos; após a primeira bola, regras e cartelas são travadas no servidor.
- **Salas simultâneas e independentes:** vários organizadores podem rodar rodadas ao mesmo tempo sem acesso cruzado entre salas.
- **Recuperação segura do organizador:** cada sala gera uma chave e um link privado de 256 bits (`#recuperar=...`). O servidor armazena apenas o hash SHA-256 no banco e nunca expõe o segredo no PDF nem no painel público.
- **Sorteio à prova de repetição e concorrência:** cada bola é gravada no banco dentro de transação InnoDB com `SELECT ... FOR UPDATE`, restrições `UNIQUE`, `request_id` idempotente e verificação de `expected_draw_count` (rejeita duplo clique, nova tentativa desatualizada ou duas abas com `409 STALE_STATE`).
- **Recuperação após recarregamento ou queda de rede:** o estado sempre é restaurado do servidor; se a resposta de um sorteio se perder, o app consulta `check_request_id` no servidor antes de tentar novamente.
- **Conferência e empate:** o organizador digita o código impresso da cartela; o servidor confere contra as bolas realmente sorteadas, destaca as linhas vencedoras e registra **empate** se duas ou mais cartelas completarem uma quina válida na mesma bola. A conferência **não** encerra automaticamente a rodada.
- **Cartelas em PDF A4:** 4 cartelas por folha A4 em grade 2 × 2 (na vertical), margens de impressão, linhas de corte entre elas, fundo branco e alto contraste em preto e branco, códigos únicos e reimpressão idêntica a partir do banco.
- **Painel público somente leitura:** link separado (`acompanhar.php?sala=...`) para os jogadores acompanharem ao vivo por consulta periódica simples (sem WebSocket).
- **Modo offline instalável (PWA — “Jogar neste celular”):** funciona sem internet e sem conta no Android (Chrome) e no iPhone (Safari), salvando cada bola no **IndexedDB** antes de exibir, gerando/reimprimindo cartelas em PDF A4 (4 por folha, 100% local, sem CDN), com exportar/importar backup JSON e sem nunca guardar em cache respostas privadas da API, chaves de recuperação ou credenciais do Instagram.

---

## Estrutura de pastas

```text
bingo/
├── config/
│   ├── config.example.php   # Modelo de configuração (banco + Instagram, sem segredos)
│   ├── config.php           # Credenciais reais (NÃO enviar ao Git; manter fora da pasta pública)
│   └── gambare.php          # Configuração simples do card fixo "Serviços da Gambare"
├── database/
│   ├── schema.sql                    # Esquema completo MySQL/MariaDB (InnoDB, utf8mb4)
│   └── migrations/
│       └── 001_add_prizes.sql        # Migração segura para bancos já existentes (múltiplos prêmios)
├── lib/
│   └── fpdf/                # Biblioteca FPDF 1.86 em PHP puro (já incluída)
├── scripts/
│   └── sync_instagram.php   # Atualização periódica via Cron Job (CLI, fora da pasta pública)
├── storage/
│   └── cache/               # Cache JSON local gerado pelo cron (fora da pasta pública e do Git)
├── src/                     # Núcleo PHP (fora da pasta pública)
├── public/                  # Raiz pública web (conteúdo vai para public_html na Hostinger)
│   ├── .htaccess
│   ├── _bootstrap.php
│   ├── index.php            # Criar ou recuperar sala
│   ├── sala.php             # Painel do organizador
│   ├── acompanhar.php       # Painel somente leitura para jogadores
│   ├── api.php              # API JSON
│   ├── pdf.php              # Download do PDF A4 (restrito ao organizador)
│   └── assets/
│       ├── css/style.css
│       └── js/
├── composer.json            # Opcional (caso queira gerenciar FPDF via Composer)
└── README.md
```

---

## Biblioteca de PDF (PHP puro) — Com e sem Composer

O projeto usa **FPDF 1.86**, escrito 100% em PHP puro (sem extensões nativas extras).

### Opção A — Publicação sem Composer (padrão já incluído)

A pasta `lib/fpdf/` já está incluída no projeto com os arquivos oficiais do FPDF 1.86 (`fpdf.php`, `font/` e `license.txt`). Basta enviar essa pasta junto com `src/` e `config/` — **não é necessário ter Composer na hospedagem**.

### Opção B — Instalar ou atualizar via Composer (opcional)

Se preferir gerenciar a dependência com Composer no seu computador antes de publicar:

```powershell
composer install --no-dev --optimize-autoloader
```

O `src/Bootstrap.php` detecta automaticamente `vendor/setasign/fpdf/fpdf.php` (se existir) ou usa `lib/fpdf/fpdf.php` como padrão. Para publicar em hospedagem sem Composer usando `vendor/`, basta enviar a pasta `vendor/` completa gerada localmente junto com o restante do projeto (fora de `public_html/`).

---

## Como testar localmente no Windows

### Pré-requisitos

- **PHP 8.1+** com extensões `pdo_mysql`, `mbstring`, `openssl`, `iconv` e `gd` (para embutir a logo PNG com transparência no PDF; ativas por padrão no XAMPP/Laragon e na Hostinger).
- **MySQL 8.0+** ou **MariaDB 10.4+** com engine InnoDB (incluído no XAMPP/Laragon ou ZIP oficial do MariaDB).

### Passo a passo no PowerShell

1. **Crie o banco e importe o esquema SQL:**

```powershell
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS bingo_recreativo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content -Raw .\database\schema.sql | mysql -u root -p bingo_recreativo
```

*(Se usar XAMPP/Laragon com phpMyAdmin, basta criar o banco `bingo_recreativo` e importar o arquivo `database/schema.sql` pela aba **Importar**.)*

2. **Crie o arquivo de configuração local:**

```powershell
Copy-Item .\config\config.example.php .\config\config.php
```

Edite `config\config.php` com `host`, `port`, `database`, `username` e `password` do seu MySQL/MariaDB local.

3. **Inicie o servidor embutido do PHP apontando exclusivamente para `public/`:**

```powershell
php -S 127.0.0.1:8088 -t public
```

4. **Acesse no navegador:**

- Página inicial (criar/recuperar sala): `http://127.0.0.1:8088/`
- Painel público dos jogadores: use o link gerado dentro do painel do organizador (`http://127.0.0.1:8088/acompanhar.php?sala=...`)

---

## Como configurar o banco de dados no hPanel (Hostinger)

1. Acesse o **hPanel** da Hostinger e selecione sua hospedagem.
2. No menu lateral, vá em **Bancos de Dados → Gerenciamento**.
3. Crie um novo banco de dados MySQL:
   - Informe o nome do banco (ex.: `u123456789_bingo`), o usuário (ex.: `u123456789_bingouser`) e gere uma senha forte.
   - Anote o **Host** (normalmente `localhost` ou `127.0.0.1`), **Nome do banco**, **Usuário** e **Senha**.
4. Clique em **Entrar no phpMyAdmin** ao lado do banco recém-criado.
5. No phpMyAdmin, selecione o banco à esquerda, abra a aba **Importar**, escolha o arquivo `database/schema.sql` e clique em **Executar**.
6. Confirme que as 5 tabelas (`rooms`, `room_prizes`, `drawn_balls`, `cards`, `card_verifications`) foram criadas com mecanismo **InnoDB** e collation **utf8mb4_unicode_ci**.

### Atualizando um banco já existente (Migração de salas antigas para múltiplos prêmios)

Se o banco já estava em uso antes da versão com múltiplos prêmios, **não apague o banco**. Aplique a migração idempotente `database/migrations/001_add_prizes.sql`, que adiciona `room_prizes` e `prize_order` e converte automaticamente todas as salas antigas em bingos de **1 prêmio**, preservando todas as bolas, cartelas e conferências:

- **No Windows (PowerShell):**
  ```powershell
  Get-Content -Raw .\database\migrations\001_add_prizes.sql | mysql -u root -p bingo_recreativo
  ```
- **Na Hostinger (hPanel → phpMyAdmin):**
  1. Faça um backup (aba **Exportar**) antes de aplicar.
  2. Selecione o banco do Bingando, abra a aba **Importar**, escolha `database/migrations/001_add_prizes.sql` e clique em **Executar**.

---

## Como publicar na Hostinger (mantendo segredos fora de `public_html`)

A arquitetura já está preparada para manter senhas e código-fonte fora da pasta acessível pela internet:

1. No **Gerenciador de Arquivos** do hPanel (ou via SFTP/FTPS), acesse a pasta do domínio (um nível **acima** de `public_html/`), por exemplo:
   `/home/u123456789/domains/seudominio.com.br/`
2. Crie uma pasta chamada **`bingo-app`** fora de `public_html/` e envie para dentro dela:
   - `config/config.php` (criado a partir de `config.example.php` com as credenciais do banco do hPanel e `'debug' => false`)
   - `src/`
   - `lib/` (ou `vendor/` se instalou via Composer)
   - `database/` *(opcional, apenas para referência)*
3. Envie o **conteúdo** da pasta local `public/` para dentro de `public_html/` (ou para uma subpasta pública, como `public_html/bingo/`).
   - Estrutura final no servidor:
     ```text
     /home/u123456789/domains/seudominio.com.br/
     ├── bingo-app/            # PRIVADO (fora da web)
     │   ├── config/config.php
     │   ├── lib/fpdf/
     │   └── src/
     └── public_html/          # PÚBLICO (raiz web)
         ├── .htaccess
         ├── _bootstrap.php
         ├── index.php
         ├── sala.php
         ├── acompanhar.php
         ├── api.php
         ├── pdf.php
         └── assets/
     ```
   - O arquivo `public/_bootstrap.php` procura automaticamente a pasta privada em `../` ou `../bingo-app/`.
   - Se publicar em uma subpasta como `public_html/bingo/`, ajuste o array `$candidates` em `public/_bootstrap.php` para incluir `dirname(__DIR__, 2) . '/bingo-app'`.
4. No hPanel, em **Avançado → Configuração PHP**, confirme que a versão do PHP está em **8.1, 8.2 ou 8.3** com `pdo_mysql`, `mbstring`, `openssl`, `iconv` e `gd` ativos.
5. Ative o **SSL/HTTPS** no domínio para que o cookie de sessão seja marcado como `Secure` automaticamente.
6. Faça um teste rápido: crie uma sala, gere 2 cartelas, baixe o PDF, sorteie uma bola e confirme que `https://seudominio.com.br/config/config.php` retorna **404** (inacessível pela web).

---

## Como fazer backup

### Backup do banco de dados

- **Pelo hPanel (Hostinger):**
  1. Acesse **Arquivos → Backups** para backups automáticos da conta, ou
  2. Abra **Bancos de Dados → phpMyAdmin**, selecione o banco, clique em **Exportar → Rápido → SQL → Executar** e guarde o arquivo `.sql` em local seguro.
- **Pela linha de comando (`mysqldump` / `mariadb-dump`):**
  ```powershell
  mysqldump --single-transaction --routines --triggers -h 127.0.0.1 -u SEU_USUARIO -p bingo_recreativo > backup-bingo-2026-12-18.sql
  ```
  *(A opção `--single-transaction` garante um snapshot consistente das tabelas InnoDB sem travar as rodadas em andamento.)*

### Backup dos arquivos

- Mantenha o código-fonte versionado (sem `config/config.php`) e guarde uma cópia criptografada do `config/config.php` em um cofre de senhas.
- Como os PDFs são gerados sob demanda a partir das cartelas gravadas na tabela `cards`, **o backup do banco de dados já preserva integralmente todas as salas, regras, históricos, cartelas e conferências**.

### Restauração de backup

```powershell
Get-Content -Raw .\backup-bingo-2026-12-18.sql | mysql -h 127.0.0.1 -u SEU_USUARIO -p bingo_recreativo
```

---

## Área de divulgação da Gambare (Card fixo + Publicações recentes)

A divulgação da Gambare é composta por dois blocos independentes, sem pop-ups nem anúncios flutuantes:

- **Card fixo (“Serviços da Gambare”):** exibido abaixo dos botões da tela inicial (`index.php`) e somente quando a rodada é encerrada (`sala.php`). Nunca aparece durante o sorteio, no painel de acompanhamento (`acompanhar.php`) nem no PDF. Funciona de forma independente do Instagram.
- **Publicações recentes (até 3 posts):** exibido **apenas na tela inicial**, logo abaixo do card fixo, carregado de forma assíncrona a partir do cache no servidor. Se a conta não estiver autorizada, o token expirar, a API falhar, não houver posts ou o aparelho estiver offline, o bloco fica oculto e apenas o card fixo é mantido.

### 1. Onde trocar imagem, texto e link do card fixo

Edite o arquivo [config/gambare.php](config/gambare.php) (fora da pasta pública):

```php
return [
    'enabled' => true,
    'title' => 'Serviços da Gambare',
    'text' => 'Sites, artes para redes sociais e materiais personalizados para o seu negócio',
    'logo_path' => 'img/logo_gambare.png',
    'logo_alt' => 'Logo Gambare',
    'cta_label' => 'Conheça nossos serviços',
    'cta_url' => '', // Preencha com https://... para exibir o botão; deixe vazio para ocultar
];
```

### 2. Onde configurar a conta oficial do Instagram (API oficial da Meta — somente leitura)

A integração usa exclusivamente a **API oficial da Meta com Instagram Login** (`https://graph.instagram.com/me/media`), **apenas para leitura** (sem raspagem e sem permissões de mensagens, comentários ou publicação). Os jogadores não precisam fazer login.

1. O responsável pela conta profissional da Gambare autoriza o aplicativo na Meta com permissão somente leitura (`instagram_business_basic`) e gera o **token de longa duração**.
2. Edite `config/config.php` (**fora da pasta pública e ignorado pelo Git**) na seção `'instagram'`:
   ```php
   'instagram' => [
       'enabled' => true,
       'profile_handle' => 'SEU_PERFIL_OFICIAL', // somente após confirmar o @ oficial da Gambare
       'access_token' => 'SEU_TOKEN_DE_LONGA_DURACAO',
       'max_posts' => 3,
       'cache_ttl_seconds' => 7200,
       'request_timeout_seconds' => 8,
   ],
   ```
3. Faça uma sincronização manual inicial para validar:
   ```powershell
   php .\scripts\sync_instagram.php
   ```
   O cache será gravado em `storage/cache/instagram_posts.json`.

### 3. Como agendar a atualização periódica na hospedagem (Hostinger hPanel)

As publicações são atualizadas no servidor por tarefa agendada (nunca a cada visita de jogador):

1. Na publicação na Hostinger, envie também as pastas `scripts/` e `config/gambare.php` para dentro de `bingo-app/` (fora de `public_html/`) e garanta permissão de escrita em `bingo-app/storage/cache/`.
2. No **hPanel**, acesse **Avançado → Cron Jobs**.
3. Crie um Cron Job do tipo **PHP** (ou Personalizado) para rodar a cada 1 hora (ou a cada 30 minutos):
   ```text
   0 * * * * /usr/bin/php /home/u123456789/domains/seudominio.com.br/bingo-app/scripts/sync_instagram.php >/dev/null 2>&1
   ```
4. *(Lembrete de manutenção)* Tokens de longa duração da Instagram API têm validade de 60 dias e devem ser renovados periodicamente pelo responsável pela conta; caso expirem, o app oculta automaticamente o bloco de publicações e mantém o card fixo funcionando normalmente.

---

## Notas de segurança

- Todas as consultas SQL utilizam **prepared statements** via PDO (`PDO::ATTR_EMULATE_PREPARES => false`).
- A chave privada do organizador tem **256 bits de entropia** (`random_bytes(32)`), é armazenada somente como **hash SHA-256** e trafega no link de recuperação via fragmento `#recuperar=...` (não enviado ao servidor em logs HTTP).
- Todas as ações mutáveis do organizador exigem sessão autenticada para a sala específica (`public_code`) e cabeçalho `X-CSRF-Token` validado em tempo constante (`hash_equals`).
- Cookies de sessão usam `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1` e `Secure` em conexões HTTPS.
