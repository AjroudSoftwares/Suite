// Ajroud Suite on Azure App Service (Linux, one container). docs: deploy/azure/README.md
//   az deployment group create -g <resource-group> -f deploy/azure/main.bicep -p siteName=<name> companyName='<company>' adminPassword='<12+ chars>'
// azuredeploy.json (the "Deploy to Azure" button) is this file compiled: az bicep build -f main.bicep --outfile azuredeploy.json

@description('Name of the site, also its address: https://<name>.azurewebsites.net (letters, digits and hyphens).')
@minLength(2)
@maxLength(60)
param siteName string

@description('Your company name, shown on the site and in emails.')
param companyName string

@description('Username of the first admin.')
param adminUser string = 'admin'

@description('Password of the first admin (12 characters or more). Used at the first start only.')
@secure()
@minLength(12)
param adminPassword string

@description('Email of the first admin (optional).')
param adminEmail string = ''

@description('Who receives contact and meeting requests, comma-separated (optional, can be set later).')
param ownerEmails string = ''

@description('How the site sends emails, e.g. smtp://user:password@smtp.example.com:587. Empty: no emails are sent.')
@secure()
param mailerDsn string = ''

@description('Sender address of the emails (a domain the mail transport may send for). Empty: the admin email.')
param mailerSender string = ''

@description('Enterprise licence key (optional).')
@secure()
param licence string = ''

@description('Enterprise (cloud module): connection string of an Azure storage account for uploads and off-site backups (optional).')
@secure()
param storageConnectionString string = ''

@description('With storageConnectionString: prefix of the containers of this site, to share one storage account (e.g. acme-).')
param blobPrefix string = ''

@description('Container image. Enterprise: an image you built with your Composer token (see deploy/azure/README.md).')
param image string = 'ghcr.io/ajroudsoftwares/suite:latest'

@description('App Service plan size. B1 is enough for a company site.')
@allowed(['B1', 'B2', 'B3', 'S1', 'P0v3', 'P1v3'])
param sku string = 'B1'

param location string = resourceGroup().location

@description('Resource id of an existing App Service plan to share (several small sites per plan, one instance each). Empty: a plan of its own.')
param existingPlanId string = ''

@description('Tags on the site (suite-cloud uses suite-customer).')
param tags object = {}

var appSettings = concat([
  // /home is the persistent storage of App Service: the database, secret, backups and company profile live there.
  { name: 'WEBSITES_ENABLE_APP_SERVICE_STORAGE', value: 'true' }
  { name: 'SUITE_DATA_DIR', value: '/home/data' }
  { name: 'WEBSITES_PORT', value: '80' }
  { name: 'WEBSITES_CONTAINER_START_TIME_LIMIT', value: '600' }
  { name: 'SUITE_ADMIN', value: adminUser }
  { name: 'SUITE_ADMIN_PASSWORD', value: adminPassword }
  { name: 'SUITE_ADMIN_EMAIL', value: adminEmail }
  { name: 'SUITE_COMPANY', value: companyName }
  { name: 'SUITE_WEBSITE', value: 'https://${siteName}.azurewebsites.net' }
  { name: 'MAILER_DSN', value: empty(mailerDsn) ? 'null://null' : mailerDsn }
  { name: 'MAILER_SENDER', value: empty(mailerSender) ? adminEmail : mailerSender }
], empty(ownerEmails) ? [] : [
  // Unset, the image's defaults apply (examples that receive nothing).
  { name: 'OWNER_EMAILS', value: ownerEmails }
  { name: 'ALERT_EMAIL_TO', value: ownerEmails }
], empty(licence) ? [] : [
  { name: 'SUITE_LICENCE', value: licence }
], empty(storageConnectionString) ? [] : [
  { name: 'AZURE_STORAGE_CONNECTION_STRING', value: storageConnectionString }
  { name: 'AZURE_BLOB_PREFIX', value: blobPrefix }
  { name: 'MEDIA_STORAGE', value: 'azure' }
])

resource plan 'Microsoft.Web/serverfarms@2023-12-01' = if (empty(existingPlanId)) {
  name: '${siteName}-plan'
  location: location
  kind: 'linux'
  // One instance: the database is a SQLite file, which only one server may write.
  sku: { name: sku, capacity: 1 }
  properties: { reserved: true }
}

resource site 'Microsoft.Web/sites@2023-12-01' = {
  name: siteName
  location: location
  tags: tags
  kind: 'app,linux,container'
  properties: {
    serverFarmId: empty(existingPlanId) ? plan.id : existingPlanId
    httpsOnly: true
    clientAffinityEnabled: false
    siteConfig: {
      linuxFxVersion: 'DOCKER|${image}'
      alwaysOn: true
      http20Enabled: true
      minTlsVersion: '1.2'
      ftpsState: 'Disabled'
      healthCheckPath: '/health'
      appSettings: appSettings
    }
  }
}

output url string = 'https://${site.properties.defaultHostName}'
output admin string = 'https://${site.properties.defaultHostName}/admin/'
