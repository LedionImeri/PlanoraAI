# Planora AI

**Intelligent Schedule Planning and Task Management System**: a university Software Engineering project built with native PHP 8, MySQL and vanilla JavaScript, with real **xAI Grok** AI integration.

Planora AI keeps your tasks, deadlines and calendar in one place and uses Grok to turn them into realistic daily schedules and weekly plans, analyse priorities, recommend time allocation, find scheduling conflicts, suggest productivity improvements, and answer questions in a chat.

---

## Features

| Area | What you can do |
|---|---|
| **Authentication** | Register, log in/out, secure bcrypt passwords, hardened sessions, login throttling, profile and password management, account deletion |
| **Dashboard** | Total / completed / pending / overdue tasks, completion ring and on-time rate, today's schedule, upcoming 7 days, tasks completed per day, scheduled hours per day, breakdown by category and priority, conflict alert |
| **Tasks** | Create, edit, delete; description, start date, deadline, priority (low → urgent), category, time estimate, status; search, filters, sorting, grouping by deadline |
| **Calendar** | Day, week and month views; create, edit and delete events; all-day events; link an event to a task; working hours shading; **conflict detection** with a "Save anyway" option and ⚠ markers |
| **Grok AI** | 1) Daily schedule 2) Weekly plan 3) Priority analysis (one-click apply) 4) Time allocation 5) Conflict and risk analysis 6) Productivity score and tips 7) Chatbot with saved conversations, all based on your real data |
| **More** | Categories with colours, in-app notifications (overdue, due soon, starting soon), dark and light modes, responsive mobile layout, keyboard shortcuts (`/` search, `Esc` close) |

## Tech stack

PHP 8.1+ (no framework) · MySQL / MariaDB · PDO · HTML5 · CSS3 · vanilla JavaScript · PHP cURL · xAI Grok API · XAMPP · phpMyAdmin · Git

No React, Vue, Angular, Node.js, Laravel, OpenAI or Gemini.

---

## Installation (Windows + XAMPP)

1. **Install XAMPP** (PHP 8.1 or newer) from https://www.apachefriends.org and start **Apache** and **MySQL** in the XAMPP Control Panel.

2. **Copy the project** to:
   ```
   C:\xampp\htdocs\PlanoraAI
   ```
   or clone it:
   ```powershell
   git clone https://github.com/<your-user>/PlanoraAI.git C:\xampp\htdocs\PlanoraAI
   ```

3. **Create the database:** open http://localhost/phpmyadmin → **Import** → choose `database/planora_ai.sql` → **Import**.
   (Or from a terminal:)
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root < C:\xampp\htdocs\PlanoraAI\database\planora_ai.sql"
   ```
   This creates the `planora_ai` database with all tables. No demo users are inserted.

4. **Configure the Grok API key:**
   ```powershell
   Copy-Item C:\xampp\htdocs\PlanoraAI\app\config\config.local.example.php C:\xampp\htdocs\PlanoraAI\app\config\config.local.php
   ```
   Open `app/config/config.local.php` and paste your key from https://console.x.ai (API Keys). The file is ignored by Git, so the key is never committed and never sent to the browser.

5. **Open the app:** http://localhost/PlanoraAI/ → **Create an account**.

6. On **AI Assistant**, click **Test connection** to check the Grok setup.

### Configuration reference (`app/config/config.php`)

| Key | Default | Notes |
|---|---|---|
| `db.*` | `127.0.0.1`, `root`, empty password, `planora_ai` | Override the password in `config.local.php` if your MySQL has one |
| `grok.model` | `grok-4.3` | Any chat model from https://docs.x.ai/developers/models (for example `grok-4.7`) |
| `grok.fallback_models` | `grok-4.7`, `grok-4.6`, … | Tried automatically if the configured model is not available for your key; after that, the app asks `GET /v1/models` |
| `grok.rate_limit_per_hour` | `60` | App-side limit per user |
| `grok.timeout` | `90` s | |
| `grok.ca_bundle` | empty | Path to `cacert.pem` if cURL cannot verify SSL on your PC |
| `app.env` | `development` | Set `production` to hide error details |
| `app.session_lifetime` | `7200` s | Idle timeout |

The API key can also come from the environment variable `XAI_API_KEY`.

### Troubleshooting
- **"SSL certificate problem"** when testing Grok: download https://curl.se/ca/cacert.pem to `C:\xampp\php\extras\ssl\cacert.pem` and set `'ca_bundle' => 'C:/xampp/php/extras/ssl/cacert.pem'` in `config.local.php`.
- **"The Grok API key was rejected"**: check the key and that your xAI account has credits.
- **Blank page or 500 error**: check `storage/logs/php-error.log` and `storage/logs/app.log`.
- **Port 80 busy**: change Apache's port in XAMPP and open `http://localhost:<port>/PlanoraAI/`.

---

## Using Planora AI (user guide)

1. **Register** and sign in. Five categories are created for you (Work, Study, Personal, Health, Other).
2. Open **Profile & settings**: set your working hours and timezone. Grok only schedules work inside your working hours.
3. **Tasks → New task**: add a title, deadline, priority, category and estimate. The more detail you give, the better the AI plans.
4. **Calendar**: click a time slot to add fixed events (lectures, meetings). If two events overlap, you get a warning. Use **To schedule → +** to block time for a task.
5. **AI Assistant → AI Planner**: pick *Daily* or *Weekly* and a date, add instructions if you like ("gym at 18:00"), then **Generate with Grok**. Review the plan and click **Add to calendar**.
6. **AI Assistant → Insights**: run *Analyse priorities* (apply suggested priorities with one click), *Time allocation*, *Scheduling conflicts* or *Productivity tips*.
7. **AI Assistant → Chat**: ask anything about your schedule ("Which deadlines are at risk this week?"). Conversations are saved.
8. The **Dashboard** tracks progress; the 🔔 bell shows reminders.

---

## Testing

```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\PlanoraAI\tests\run.php
```

34 unit and integration tests (97 assertions). They cover validation, conflict detection, security helpers, CRUD, authorisation between users, statistics, AI plan storage and cascades. Integration tests create and delete their own temporary users. The full report is in [docs/07-Week7-Testing-Report.md](docs/07-Week7-Testing-Report.md).

---

## Project structure

```
PlanoraAI/
├── index.php · login.php · register.php · logout.php
├── dashboard.php · tasks.php · calendar.php · assistant.php
├── categories.php · notifications.php · profile.php
├── api/                JSON endpoints (tasks, events, categories, notifications, profile, ai)
├── app/
│   ├── bootstrap.php   config, autoloader, security headers, session
│   ├── config/         config.php, config.local.example.php (config.local.php = secrets)
│   ├── core/           Database, Session, Auth, Csrf, Validator, Api, helpers
│   ├── models/         User, Category, Task, Event, Schedule, Notification, Conversation
│   ├── services/       GrokClient, GrokException, AiService, ConflictDetector,
│   │                   StatsService, NotificationService
│   └── views/          layout/ and partials/
├── assets/             css/app.css, js/*.js, img/logo.svg
├── database/           planora_ai.sql
├── docs/               weekly documents, diagrams, presentation
├── storage/            logs/, cache/ (blocked from the web)
└── tests/              run.php + *Test.php
```

## Security

- PDO prepared statements for every query; `ORDER BY` values only from a whitelist
- `password_hash()` / `password_verify()` with automatic rehash
- CSRF tokens on all forms and API writes (`X-CSRF-Token` header)
- Output escaping (`e()`), safe Markdown rendering, strict Content-Security-Policy
- Session hardening: strict mode, HttpOnly, SameSite=Lax, ID regeneration on login, idle timeout, user-agent binding
- Login throttling (5 failures per account, 20 per IP, per 15 minutes)
- Ownership check in every model query; foreign ids return 404
- `.htaccess` blocks `app/`, `database/`, `storage/`, `tests/` and dotfiles
- Grok API key stored only on the server; per-user AI rate limit; every AI call logged

## Documentation (8-week plan)

| Week | Document |
|---|---|
| 1 | [Proposal and requirements](docs/01-Week1-Proposal-and-Requirements.md) |
| 2 | [System design: architecture, UML, ER, API](docs/02-Week2-System-Design.md) · [printable diagrams](docs/diagrams/diagrams.html) |
| 3 | [UI/UX prototype and environment setup](docs/03-Week3-UI-UX-Prototype-and-Setup.md) |
| 4–6 | [Development iterations and progress reports](docs/04-06-Development-Iterations.md) |
| 7 | [Testing report](docs/07-Week7-Testing-Report.md) |
| 8 | [Final report](docs/08-Week8-Final-Report.md) · [Presentation slides](docs/presentation/index.html) |

## License

Educational project. Built for the course *Project – Software Engineering*.
