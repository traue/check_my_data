<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.0+-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.0+">
  <img src="https://img.shields.io/badge/MySQL-5.7+-4479A1?style=for-the-badge&logo=mysql&logoColor=white" alt="MySQL 5.7+">
  <img src="https://img.shields.io/badge/LGPD-Conforme-2EA043?style=for-the-badge&logo=shield&logoColor=white" alt="LGPD">
  <img src="https://img.shields.io/badge/Licença-MIT-blue?style=for-the-badge" alt="MIT License">
</p>

<h1 align="center">🔍 Check My Data</h1>

<p align="center">
  <strong>Sistema de verificação e confirmação de dados pessoais</strong><br>
  Seguro, responsivo, em conformidade com a LGPD e com modo escuro.
</p>

---

## 📋 Sobre

**Check My Data** é um sistema web que permite a cidadãos consultarem, confirmarem e corrigirem seus dados pessoais armazenados por uma organização. Conta com painel administrativo completo para gestão de registros, importação/exportação de dados, auditoria e gerenciamento de usuários.

---

## ✨ Funcionalidades

### Área Pública

| Recurso | Descrição |
|---------|-----------|
| 🔎 **Consulta por CPF** | Busca validada de dados pessoais |
| ✅ **Confirmação de dados** | Cidadão confirma veracidade com consentimento LGPD |
| ✏️ **Edição de dados** | Correção de informações antes da confirmação |
| 📝 **Auto-cadastro** | Registro público com CAPTCHA matemático |
| 📜 **Política de privacidade** | Página LGPD completa com bases legais |
| 🌙 **Modo escuro** | Alterna entre tema claro e escuro com persistência |

### Painel Administrativo

| Recurso | Descrição |
|---------|-----------|
| 📊 **Dashboard** | Estatísticas, busca e filtros avançados |
| 👥 **CRUD de pessoas** | Adicionar, editar, excluir, destravar registros |
| 📥 **Importação** | Upload de CSV e XLSX com preview e mapeamento |
| 📤 **Exportação** | CSV filtrado com seleção de campos e preview AJAX |
| 👤 **Gestão de usuários** | Criar, editar, excluir admins; desbloquear contas |
| 📋 **Log de auditoria** | Registro completo de todas as ações com filtros |
| 🔑 **Alterar senha** | Com validação de força e confirmação |

---

## 🛡️ Segurança

- **CSRF Protection** — Tokens `random_bytes(32)` validados com `hash_equals()`
- **Rate Limiting** — Limite de 10 requisições por IP a cada 15 minutos
- **Bloqueio de Login** — 5 tentativas → bloqueio de 15 minutos
- **Senhas** — Bcrypt com custo 12
- **Sessões** — `httponly`, `secure`, `samesite=Strict`, regeneração de ID
- **HTTP Headers** — CSP, X-Frame-Options DENY, X-Content-Type-Options nosniff
- **Uploads** — Diretório bloqueado via `.htaccess`
- **SQL Injection** — Prepared statements em todas as queries
- **XSS** — `htmlspecialchars()` em toda saída

---

## 📐 LGPD

- ✅ Consentimento explícito com registro de IP e timestamp
- ✅ Log de auditoria de todos os acessos e ações
- ✅ Log de exportações (quem exportou, quais campos, filtros usados)
- ✅ Política de privacidade com bases legais detalhadas
- ✅ Direito de acesso, retificação e portabilidade dos dados

---

## 📁 Estrutura do Projeto

```
check_my_data/
├── .env.example            # Template de variáveis de ambiente
├── .gitignore              # Arquivos ignorados pelo Git
├── .htaccess               # Proteção do .env via Apache
├── config.php              # Configuração central + helpers
├── database.sql            # Schema do banco de dados
├── setup_admin.php         # Criação de tabelas e admin padrão
│
├── index.php               # Consulta pública por CPF
├── consulta.php            # Exibição e confirmação de dados
├── editar.php              # Edição de dados (pré-confirmação)
├── cadastrar.php           # Auto-cadastro público com CAPTCHA
├── politica_privacidade.php# Política de privacidade LGPD
│
├── admin/
│   ├── index.php           # Redirect → login.php
│   ├── login.php           # Login com bloqueio de tentativas
│   ├── logout.php          # Encerramento seguro de sessão
│   ├── painel.php          # Dashboard principal
│   ├── adicionar.php       # Adicionar pessoa
│   ├── editar_pessoa.php   # Editar pessoa
│   ├── excluir.php         # Excluir pessoa
│   ├── destravar.php       # Destravar dados confirmados
│   ├── exportar.php        # Interface de exportação
│   ├── exportar_processar.php # Geração do CSV
│   ├── importar.php        # Importação CSV/XLSX
│   ├── audit_log.php       # Visualizador de auditoria
│   ├── alterar_senha.php   # Alteração de senha
│   ├── usuarios.php        # Listagem de admins
│   ├── usuario_adicionar.php # Criar admin
│   ├── usuario_editar.php  # Editar admin
│   └── usuario_excluir.php # Excluir admin
│
├── assets/
│   ├── style.css           # CSS unificado + modo escuro
│   └── theme.js            # Alternador de tema com localStorage
│
├── includes/
│   └── SpreadsheetReader.php # Leitor CSV/XLSX (sem dependências)
│
└── uploads/
    ├── .htaccess           # Deny from all
    └── .gitignore          # Ignora uploads versionados
```

---

## 🚀 Instalação

### Pré-requisitos

- PHP **8.0+** (com extensões: `pdo_mysql`, `mbstring`, `zip`)
- MySQL **5.7+** ou MariaDB **10.3+**
- Apache com `mod_rewrite` habilitado

### Passo a passo

```bash
# 1. Clone o repositório
git clone https://github.com/seu-usuario/check_my_data.git
cd check_my_data

# 2. Configure as variáveis de ambiente
cp .env.example .env
nano .env   # Edite com suas credenciais do banco

# 3. Crie o banco de dados e as tabelas
#    Opção A — via SQL direto:
mysql -u root -p < database.sql

#    Opção B — via navegador:
#    Acesse https://seudominio.com/setup_admin.php

# 4. Acesse o sistema
#    Público:  https://seudominio.com/
#    Admin:    https://seudominio.com/admin/
```

### Credenciais padrão

| Usuário | Senha |
|---------|-------|
| `admin` | `admin123` |

> ⚠️ **Altere a senha imediatamente** após o primeiro login em **Admin → Alterar Senha**.

### Pós-instalação

```bash
# IMPORTANTE: remova o setup em produção
rm setup_admin.php
```

---

## ⚙️ Variáveis de Ambiente

| Variável | Descrição | Padrão |
|----------|-----------|--------|
| `DB_HOST` | Host do banco de dados | `localhost` |
| `DB_NAME` | Nome do banco de dados | `check_my_data` |
| `DB_USER` | Usuário do banco | `root` |
| `DB_PASS` | Senha do banco | *(vazio)* |
| `DB_CHARSET` | Charset da conexão | `utf8mb4` |

---

## 🖥️ Tecnologias

| Componente | Tecnologia |
|------------|------------|
| **Backend** | PHP puro (sem framework) |
| **Banco de Dados** | MySQL / MariaDB + PDO |
| **Frontend** | HTML5, CSS3 (variáveis CSS), JS vanilla |
| **Leitor XLSX** | ZipArchive + DOMDocument (sem dependências) |
| **CAPTCHA** | Matemático (sessão PHP, sem API externa) |
| **Senhas** | `password_hash()` com bcrypt custo 12 |
| **Timezone** | `America/Sao_Paulo` (PHP + MySQL) |

---

## 🌙 Modo Escuro

O sistema inclui modo escuro completo com:
- Botão flutuante 🌙/☀️ no canto inferior direito
- Persistência via `localStorage`
- Detecção automática da preferência do sistema (`prefers-color-scheme`)
- Transições suaves entre temas

---

## 📸 Screenshots

<details>
<summary>Clique para expandir</summary>

> *Adicione capturas de tela aqui após o deploy*
>
> Sugestão de capturas:
> - Tela de consulta pública
> - Página de confirmação de dados
> - Dashboard administrativo
> - Importação de planilha
> - Modo escuro vs. modo claro

</details>

---

## 🤝 Contribuindo

1. Faça um **fork** do projeto
2. Crie uma branch para sua feature (`git checkout -b feature/minha-feature`)
3. Faça commit das alterações (`git commit -m 'feat: minha nova feature'`)
4. Envie para a branch (`git push origin feature/minha-feature`)
5. Abra um **Pull Request**

---

## 📝 Licença

Este projeto está licenciado sob a [Licença MIT](LICENSE).

---

<p align="center">
  Feito com ❤️ para a conformidade com a LGPD
</p>
