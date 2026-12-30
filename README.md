# MiDinero

[![Tests](https://github.com/victorcomparini/MiDinero/actions/workflows/testes.yml/badge.svg)](https://github.com/victorcomparini/MiDinero/actions/workflows/testes.yml)

**English** | [Português](LEIA-ME.md)

A personal finance web app that won't let you forget a bill: it keeps emailing you until you mark the bill as paid.

![Home page with balances, quick expense entry, bills due this week and monthly charts](docs/inicio.png)

The interface is in Brazilian Portuguese, and so are the code and its comments.

## How it works

1. You add a bill, such as rent, set how often it repeats and choose how many days in advance to be reminded.
2. Each bill sends its own daily email, with the reminder in the subject line: "Your bill for: rent is due in 3 days".
3. If the due date passes, the emails continue: "Your bill for: rent is 2 days overdue".
4. You mark it as paid and the emails stop until the next due date.

Once a week, a summary lists everything due in the following 7 days.

| Bills of the month | Card statement | Yield simulator | On a phone |
| --- | --- | --- | --- |
| ![Overdue, upcoming and paid bills](docs/mes.png) | ![Card statement with purchases and installments](docs/fatura.png) | ![Yield simulator with a chart comparing deposits and total](docs/simulador.png) | ![Home page on a phone](docs/celular.png) |

| Your own dashboards | Purchase projects | Home inventory |
| --- | --- | --- |
| ![User-built dashboard about car expenses](docs/dashboard.png) | ![Fridge prices in two stores, with a price history chart](docs/projeto.png) | ![Household items by room, with warranties about to end](docs/inventario.png) |

## Features

- Sign-up with email confirmation, login and password recovery
- Bills that repeat monthly, every X months or yearly, forever or for a set time, with fixed or variable amounts and individual reminders
- Expenses and income, with an expense logged in seconds by typing just the amount and category
- Future and monthly recurring income, added to the balance only when the day comes
- Bills for the next 24 months
- Credit cards: each purchase goes to the right statement based on the closing day, in up to 48 installments
- Card statements with their own email reminders, deducted from the bank balance only when paid
- Savings with daily compound interest, showing how much you put in and how much it earned
- Yield simulator with monthly deposits, a chart and a month-by-month table
- Transfers between your own banks, which never count as spending
- Transactions filtered by period, type, category, bank or card, and payment method
- Home page with balances, bills due this week, spending by category, and income versus spending by month
- User-built dashboards: each block combines a metric, categories, a period and a chart, and blocks can be reordered
- Purchase projects: track the price of something in several stores, set a target price and turn it into an expense when you buy it
- Home inventory: furniture and appliances by room, with total value, maintenance log, photo, receipt and manual, plus an email before each warranty ends
- Multiple bank accounts, with individual and combined balances
- Custom categories
- CSV export and full account deletion
- Desktop and mobile layouts, with dark mode

## Roadmap

- [x] Phase 1: accounts, banks, categories, monthly bills and reminders
- [x] Phase 2: expenses, income and transfers between banks
- [x] Phase 3: credit cards and statements
- [x] Phase 4: savings and a yield simulator
- [x] Phase 5: user-built dashboards
- [x] Phase 6: purchase projects with price tracking
- [x] Home inventory: furniture and appliances

## Tech stack

PHP 8 with no framework, MySQL or MariaDB, and plain JavaScript and CSS. Charts are drawn in HTML and SVG, with no charting library. The only dependency is [PHPMailer](https://github.com/PHPMailer/PHPMailer), bundled with the project.

## Getting started

You need PHP 8.0 or newer, MySQL or MariaDB, and Apache with `mod_rewrite`. XAMPP includes all of them.

1. Clone the project into your web root (`C:\xampp\htdocs` on XAMPP):

       git clone https://github.com/victorcomparini/MiDinero.git

2. Copy `config/config.exemplo.php` to `config/config.php` and adjust the database settings if needed.
3. Start Apache and the database server, open http://localhost/MiDinero and create an account. The app creates the database on its own.

The app starts in test mode: emails are stored rather than sent, and you can read them at http://localhost/MiDinero/emails-locais.php. The confirmation link shows up there.

To see which reminders would go out on any given date, without changing the database:

    php bin/lembretes.php "2027-01-07 09:00"

### Updating

Run `git pull`. With `'ambiente' => 'local'`, the database updates itself the next time you open the app. On a server, run `php bin/instalar.php`. Either way, your data is kept.

### Sending real emails

Fill in the `smtp` block in `config/config.php`, set `'modo' => 'smtp'`, and run the reminder script every hour:

    0 * * * * php /path/to/MiDinero/bin/lembretes.php

## Security

- Every query filters by the logged-in user, and foreign keys include the user ID, so the database itself refuses to link one person's record to another's.
- Passwords and single-use links are stored only as hashes.
- Prepared statements, CSRF tokens on every form, escaped output and a Content Security Policy.
- Login attempts are limited, and changing the password ends all other sessions.
- Only the `public` folder is served to the browser.
- Uploaded files are checked by content, stored outside `public` under random names, and served only to their owner.

## Tests

The tests use a separate database, `midinero_teste`, which is dropped and recreated on every run:

    php tests/executar.php

GitHub Actions runs them on several PHP versions for every push.

## Project structure

| Folder | Contents |
| --- | --- |
| `public` | Pages, styles and JavaScript. The only folder the browser can reach |
| `src` | Application logic |
| `banco` | Database migrations, in order |
| `bin` | Installer and reminder script |
| `config` | Settings and credentials (`config.php` is never committed) |
| `armazenamento` | Inventory files, test emails and error log |
| `tests` | Automated tests |
| `lib` | PHPMailer 6.10.0 |

## License

[MIT](LICENSE). PHPMailer, in `lib/PHPMailer`, is licensed under the [LGPL 2.1](lib/PHPMailer/LICENSE).
