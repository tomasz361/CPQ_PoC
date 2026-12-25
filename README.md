# Downlight CPQ demo

A salesperson configures an LED downlight, sees whether it can be built, prices it, and saves a quotation and a factory bill of materials (BOM). Every product, part number and price is invented.

## Run it

Double-click `start-demo.cmd`, open http://127.0.0.1:8085 and sign in as `sales` / `downlight-demo`. It needs PHP 8.4 or later, either on the PATH or in `..\.tools\php`. On another computer, run `composer install` first.

## What it shows

| Requirement | In this demo |
|---|---|
| Rules engine | Ten rules in `config/catalogue/rules.yaml`. Each rejection gives its reason |
| Pricing | Parts, labour, target margin, quantity breaks, discount, VAT and a minimum-margin warning. Policy is in `pricing.yaml` |
| BOM | Built from the chosen options, on screen and as PDF and CSV |
| Saved quotes | Each holds a full snapshot. The database refuses changes and deletions |
| Quotation PDF | Its template is never given costs, margins or parts |
| AI request box | Suggests options with the words that support each one. The user confirms, then the rules check |

## AI

With no key, the request box uses keyword matching and says so on screen. To use Claude, add `ANTHROPIC_API_KEY=...` to `.env.local` and restart.

- **Sent:** the text typed in the box and the option names. **Never sent:** costs, prices, margins, part numbers, rules or the customer field.
- Any suggestion that isn't a listed option, or isn't backed by the user's own words, is dropped.
- To change provider, write another `src/Ai/RequestInterpreter.php` implementation.
- `php bin/console app:ai-accuracy` scores the sample requests in `tests/ai/requests.yaml`. With a key set, this makes paid API calls.

## Tests

`php vendor/bin/phpunit`. One test checks all 55,296 option combinations against rules written out separately.

## Put it online

`render.yaml` describes a free web service on [Render](https://render.com). In the Render dashboard choose **New > Blueprint**, select this repository and apply. Render generates the password for `sales`: read `SALES_PASSWORD` on the service's **Environment** page. The online copy refuses to start with the demo password above.

- The free plan sleeps after 15 minutes without visitors and takes about a minute to wake. **Saved quotes are lost each time it sleeps, restarts or is redeployed.** Keeping them needs a paid plan with a disk mounted at `/app/var`.
- To use Claude online, add `ANTHROPIC_API_KEY` on the same page. Calls are paid.
- For another host, build the `Dockerfile` and set `APP_SECRET`, `SALES_PASSWORD` and, behind an HTTPS proxy, `SYMFONY_TRUSTED_PROXIES=private_ranges`.

GitHub runs the tests on every push, then builds the container and checks it with `docker/smoke-test.sh`.

## Not included

- **Pimcore.** Product data comes from YAML files through `src/Cpq/CatalogueSource.php`. A Pimcore reader would replace `YamlCatalogueSource`.
- **MySQL or MariaDB.** The demo uses SQLite. The quote table's triggers need a MySQL version.
- Backups, and separate accounts for each salesperson.
