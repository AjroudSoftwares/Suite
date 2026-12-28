# Ajroud Suite on Azure

One App Service (Linux) running the suite's container image, with the data on the App Service's persistent storage (`/home/data`: SQLite database, secret, company profile, daily backups). Cost: one App Service plan (B1 is enough for a company site, around 13 USD a month).

## Deploy

Button (public repository): **Deploy to Azure** in the README, which opens this template (`azuredeploy.json`) in the Azure portal.

Command line:

```bash
az group create -n my-suite -l westeurope
az deployment group create -g my-suite -f deploy/azure/main.bicep \
  -p siteName=my-suite companyName='Acme' adminPassword='at-least-12-characters' ownerEmails=you@example.com
```

The first start takes a few minutes (image pull, `suite:install`); the output gives the site and admin URLs. Then:

- Emails: set `mailerDsn` at deploy time, or the `MAILER_DSN` App Setting later (Configuration → Application settings).
- Own domain: App Service → Custom domains, then a free managed certificate; update the `SUITE_WEBSITE` setting.
- Keep **one instance**: never scale out (SQLite).
- Updates: restart the app to pull the latest image (`az webapp restart -g my-suite -n my-suite`); the container backs up the database and runs migrations at start.

## Enterprise

The public image is the Community edition. Enterprise modules come from the AjroudSoftwares Composer repository, where your licence key is the password (opens with the first Enterprise release). In a clone of the repository, add it and the modules you licensed (`composer config repositories.suite composer https://ajroudsoftwares.tn/composer` then `composer require 'ajroud-suite/portal:*' …`), build your own image with your licence, push it to your registry and pass it as `image`:

```bash
COMPOSER_AUTH='{"http-basic":{"ajroudsoftwares.tn":{"username":"<licence id>","password":"<licence key>"}}}' docker compose build
docker tag <built image> <registry>/suite-enterprise:latest && docker push <registry>/suite-enterprise:latest
```

Set your licence key with the `licence` parameter (App Setting `SUITE_LICENCE`).

## Files

- `main.bicep`: the template. `azuredeploy.json`: the same, compiled for the portal button (`az bicep build -f main.bicep --outfile azuredeploy.json`; rebuild after every change).
