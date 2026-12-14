import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './e2e',
    timeout: 30_000,
    fullyParallel: false,
    reporter: [['list']],
    use: {
        baseURL: 'http://127.0.0.1:8123',
        trace: 'retain-on-failure',
    },
    webServer: {
        command: 'bash e2e/serve.sh',
        url: 'http://127.0.0.1:8123/login',
        reuseExistingServer: !process.env.CI,
        timeout: 180_000,
    },
});
