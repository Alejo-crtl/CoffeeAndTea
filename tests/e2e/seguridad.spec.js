// @ts-check
const { test, expect } = require('@playwright/test');

async function iniciarSesion(page, correo, password) {
    await page.goto('/login.php');
    await page.fill('#correo', correo);
    await page.fill('#password', password);
    await page.getByRole('button', { name: 'Entrar' }).click();
}

test('todas las páginas principales aplican CSP estricta sin errores de consola', async ({ page }) => {
    const errores = [];
    page.on('console', (msg) => {
        if (msg.type() === 'error') {
            errores.push(msg.text());
        }
    });
    page.on('pageerror', (err) => errores.push(err.message));

    for (const ruta of ['/index.php', '/carrito.php', '/login.php', '/registro.php', '/manual.php', '/anexos.php', '/video.php', '/privacidad.php', '/politica-cancelacion.php']) {
        const resp = await page.goto(ruta);
        expect(resp, `respuesta en ${ruta}`).not.toBeNull();
        expect(resp.status(), `status en ${ruta}`).toBe(200);
        const csp = resp.headers()['content-security-policy'] || '';
        expect(csp, `CSP en ${ruta}`).toContain("script-src 'self'");
        expect(csp, `CSP en ${ruta}`).toContain("style-src 'self'");
        expect(csp, `CSP sin unsafe-inline en ${ruta}`).not.toContain('unsafe-inline');
    }

    await iniciarSesion(page, 'admin@coffeeandtea.local', 'Admin123!');
    await expect(page).toHaveURL(/gestion\.php/);

    for (const ruta of ['/gestion.php?tab=pedidos', '/gestion.php?tab=caja', '/gestion.php?tab=stock', '/admin.php?tab=usuarios', '/admin.php?tab=productos', '/admin.php?tab=configuracion', '/reportes.php']) {
        const resp = await page.goto(ruta);
        expect(resp.status(), `status en ${ruta}`).toBe(200);
    }

    expect(errores, 'No debe haber errores de consola ni violaciones CSP').toEqual([]);
});

test('iniciar sesión preserva el carrito de cliente y la URL de destino', async ({ page }) => {
    // 1. Carrito preservado para cliente al iniciar sesión.
    await page.goto('/index.php');
    await page.locator('.tarjeta-producto .form-agregar button').first().click();
    await expect(page.locator('body')).toContainText('Producto agregado al carrito');

    await iniciarSesion(page, 'cliente@coffeeandtea.local', 'Cliente123!');
    await expect(page).toHaveURL(/cuenta\.php/);

    await page.goto('/carrito.php');
    await expect(page.locator('.tabla-carrito tbody tr')).toHaveCount(1);

    // 2. Logout por GET no cierra sesión; solo el botón POST cierra sesión.
    await page.goto('/logout.php');
    await page.goto('/cuenta.php');
    await expect(page).toHaveURL(/cuenta\.php/);

    await page.getByRole('button', { name: 'Salir' }).click();
    await expect(page).toHaveURL(/index\.php/);

    // 3. URL destino preservada al ser redirigido a login desde admin.php.
    await page.goto('/admin.php?tab=configuracion');
    await expect(page).toHaveURL(/login\.php/);
    await page.fill('#correo', 'admin@coffeeandtea.local');
    await page.fill('#password', 'Admin123!');
    await page.getByRole('button', { name: 'Entrar' }).click();
    await expect(page).toHaveURL(/admin\.php\?tab=configuracion/);
});

test('cancelar confirm() no bloquea el botón y admin no usa eventos inline', async ({ page }) => {
    await iniciarSesion(page, 'admin@coffeeandtea.local', 'Admin123!');
    await expect(page).toHaveURL(/gestion\.php/);

    await page.goto('/admin.php?tab=usuarios');
    // Verifica ausencia de atributos inline onclick/onsubmit.
    await expect(page.locator('[onclick], [onsubmit]')).toHaveCount(0);

    // Al cancelar la confirmación de Resetear, el botón permanece habilitado con su texto original.
    page.once('dialog', (dialog) => dialog.dismiss());
    const botonReset = page.getByRole('button', { name: 'Resetear' }).first();
    await botonReset.click();
    await expect(botonReset).toBeEnabled();
    await expect(botonReset).toHaveText('Resetear');

    // El botón Editar alterna la fila oculta usando data-toggle-target.
    const botonEditar = page.getByRole('button', { name: 'Editar' }).first();
    const targetId = await botonEditar.getAttribute('data-toggle-target');
    expect(targetId).toBeTruthy();
    await expect(page.locator('#' + targetId)).toBeHidden();
    await botonEditar.click();
    await expect(page.locator('#' + targetId)).toBeVisible();
});

test('reportes maneja fechas inválidas sin error 500', async ({ page }) => {
    await iniciarSesion(page, 'admin@coffeeandtea.local', 'Admin123!');
    await expect(page).toHaveURL(/gestion\.php/);

    const resp = await page.goto('/reportes.php?desde=2026-02-31&hasta=2026-02-31');
    expect(resp.status()).toBe(200);
    await expect(page.getByRole('heading', { name: 'Reportes' })).toBeVisible();
});

test('el formulario de cobro oculta correctamente el campo de tarjeta o efectivo', async ({ page }) => {
    await iniciarSesion(page, 'admin@coffeeandtea.local', 'Admin123!');
    await page.goto('/gestion.php?tab=pedidos&estado=PENDIENTE');
    const abrir = page.locator('a[href*="ver="]').first();
    await expect(abrir).toBeVisible();
    await abrir.click();

    const campoEfectivo = page.locator('[data-campo-efectivo]');
    const campoTarjeta = page.locator('[data-campo-tarjeta]');
    await expect(campoEfectivo).toBeVisible();
    await expect(campoTarjeta).toBeHidden();

    await page.selectOption('[data-metodo-pago]', 'TARJETA');
    await expect(campoEfectivo).toBeHidden();
    await expect(campoTarjeta).toBeVisible();
});
