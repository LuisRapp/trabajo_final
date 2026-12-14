import { test, expect } from '@playwright/test';

const EMAIL = 'admin@rennova.com';
const PASSWORD = 'e2e-secret-123';

async function iniciarSesion(page) {
    await page.goto('/login');
    await page.fill('#email', EMAIL);
    await page.fill('#password', PASSWORD);
    await page.click('[data-test="login-button"]');
    await expect(page).toHaveURL(/\/dashboard/);
}

test('login y panel de control', async ({ page }) => {
    await iniciarSesion(page);
    await expect(page.getByText('Panel de Control').first()).toBeVisible();
});

test('navega a lotes con la sesion iniciada', async ({ page }) => {
    await iniciarSesion(page);
    await page.goto('/lotes');
    await expect(page.getByRole('heading', { name: 'Lotes' })).toBeVisible();
});

test('credenciales invalidas no dejan entrar', async ({ page }) => {
    await page.goto('/login');
    await page.fill('#email', EMAIL);
    await page.fill('#password', 'password-incorrecta');
    await page.click('[data-test="login-button"]');

    await expect(page).toHaveURL(/\/login/);
    await expect(page.locator('p.text-tierra').first()).toBeVisible();
});
