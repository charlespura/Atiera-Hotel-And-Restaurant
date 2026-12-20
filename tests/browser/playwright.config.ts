import { defineConfig } from '@playwright/test';

const baseURL = 'http://127.0.0.1:8765';

export default defineConfig({
    outputDir: '../../test-results',
    reporter: 'list',
    use: {
        baseURL,
        screenshot: 'only-on-failure',
        channel: process.env.PLAYWRIGHT_CHANNEL,
    },
    webServer: {
        cwd: process.cwd(),
        command:
            'php artisan serve --host=127.0.0.1 --port=8765 --tries=1 --no-reload',
        url: baseURL,
        env: {
            APP_ENV: 'local',
            APP_URL: baseURL,
            DB_URL: '',
            DB_CONNECTION: 'mysql',
            DB_HOST: '127.0.0.1',
            DB_DATABASE: 'atiera_db_test',
            LOCAL_DB_NAME: 'atiera_db_test',
            MAIL_MAILER: 'array',
        },
    },
});
