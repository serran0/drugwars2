# Redeye

A browser trading game about smuggling by plane. You have 30 or 90 days, and 35 countries, to buy cheap, sell dear and pay off a growing debt. Every view, character and icon is an SVG drawn in code.

One luggage unit is a pack of 15. Prices follow rough street prices, so their proportions are realistic.

It is an original game in the buy-low, sell-high genre of old DOS trading games, with its own goods, cast, art and rules.

Built with Laravel 13. Needs **PHP 8.4.1 or later** with `pdo_mysql`, and **MySQL 8**. There is no front-end build step.

## Install

```bash
composer install --no-dev --optimize-autoloader
```

Point the web server at `public/`, and let it write to `storage/`, `bootstrap/cache/` and the project folder (for `.env`). Then set up the database in one of two ways.

**In the browser.** Open the site. It sends you to `/setup.php`, which asks for the MySQL details and for the code in `storage/app/setup-code.txt`. It tests the connection, runs the migrations, writes `.env` and then closes itself.

**With artisan.** Copy `.env.example` to `.env`, fill in the `DB_` lines, then run:

```bash
php artisan key:generate --force
```

```bash
php artisan migrate --force
```

Setup saves `.env` so that only the web server's user and group can read it. Run artisan as that user, for example `sudo -u www-data php artisan optimize`.

On Apache, turn on `mod_rewrite` and set `AllowOverride All` for the `public` folder, so that `public/.htaccess` is used. The game also works without it, through `index.php`.

## Deploy an update

```bash
composer install --no-dev --optimize-autoloader
```

```bash
php artisan migrate --force
```

```bash
php artisan optimize
```

## Play on your own computer

```bash
php artisan serve
```

Open http://localhost:8000. On your own computer, setup doesn't ask for the code.

## Rules in short

- **Run length** is 30 or 90 days, each with its own high-score table. Only the 90-day run lets you buy bigger apartments.
- **Countries** are each usually cheap for one of the goods and usually pay well for another. A shortage or glut can turn that around for a few days. This is dealt at random every run, and so is where your crew works.
- **Debt** grows 5% a day. Pay it wherever Mother Quill works. She is always in your home country.
- **Rumours** name a shortage or glut to come. About four in five are true.
- **Lying low** at home for a day takes off 20 heat, and up to 40 in the penthouse.
- **Heat** rises as you sell and raises the risk at customs. It fades 5 points a day.
- **Flights** over 8,000 km take two days. A private charter costs far more but has a quarter of the risk.
- **Home** is the country you choose at the start. The lender and the gun store are there. So is your stash, which nobody searches. In a 90-day run you can move up: homes go from a one-bedroom apartment (40 packs) to a penthouse suite (500), and add their full price to your score if you get out. If you are killed or jailed, they count for 75%.
- **Debt early**: clear it all from anywhere for twice the amount. In person it costs face value.
- **Couriers** cost a fee plus a ticket, and report a country's prices daily for three days.
- **Police and rivals** can stop you while you carry drugs or a gun. Pay the police or give a rival everything, or fight. You survive 25% of fights, plus 30 points for armor and 10, 20 or 30 for your gun. Losing ends the run.
- **Customs**: bluff, abandon half, or pay. Three strikes end the run.

## Code

| Path | What it holds |
| --- | --- |
| `app/Game/Rules.php` | Countries, goods and every number. Tune the balance here. |
| `app/Game/Run.php` | The rules. The server decides everything; the browser never gets hidden prices. |
| `app/Http/Controllers/GameController.php` | Saving, moves and high scores |
| `public/setup.php` | First-run database setup |
| `public/js/` | Drawing (`art.js`, `scenes.js`, `world.js`) and screens (`ui.js`) |

Players have no accounts. A cookie ties a browser to its game, and only its hash is stored.

## Test

```bash
composer install
```

```bash
php vendor/bin/phpunit
```

Tests use SQLite in memory. Set `DB_CONNECTION=mysql` and the other `DB_` variables to run them on MySQL. Use a throwaway database: the tests wipe it.

Map shapes: [Natural Earth](https://www.naturalearthdata.com/), public domain.
