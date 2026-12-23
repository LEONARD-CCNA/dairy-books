const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: '.',
  workers: 1,
  use: { baseURL: 'http://localhost:8099', channel: 'chrome', viewport: { width: 1280, height: 860 } },
  webServer: {
    command: 'rm -f /tmp/dairy-e2e.db && php bin/dairy demo && php -S localhost:8099 -t public public/index.php',
    cwd: '..',
    env: { DAIRY_DB: '/tmp/dairy-e2e.db' },
    url: 'http://localhost:8099/login',
  },
});
