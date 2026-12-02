const fs = require('fs');
const vm = require('vm');

function assert(condition, message) {
  if (!condition) throw new Error(message);
}

function buildRuntime(windowObject, navigatorObject, registration) {
  const source = fs.readFileSync('admin.php', 'utf8');
  const match = source.match(/const maybeShowDesktopNotification = function \(payload\) \{[\s\S]*?\n            \};\n            const normalizeNotifType/);
  assert(match, 'No se encontró el emisor de notificaciones en primer plano.');
  const emitter = match[0].replace(/\n            const normalizeNotifType$/, '');
  const context = vm.createContext({
    window: windowObject,
    navigator: navigatorObject,
    toAdminViewUrl: (href) => href.replace(/^router\.php/i, 'admin.php'),
    openNotificationView: () => {},
  });
  vm.runInContext(`
    const desktopNotifSeen = new Set();
    const typeMeta = { info: { label: 'Info' } };
    const canUseDesktopNotifications = function () {
      return typeof window !== 'undefined' && 'Notification' in window;
    };
    ${emitter}
    this.emitNotification = maybeShowDesktopNotification;
  `, context);
  return context.emitNotification;
}

async function main() {
  let constructorCalls = 0;
  let serviceWorkerCalls = [];
  const notificationConstructor = function () {
    constructorCalls += 1;
  };
  notificationConstructor.permission = 'granted';
  const emitWithServiceWorker = buildRuntime(
    { Notification: notificationConstructor },
    {
      serviceWorker: {
        ready: Promise.resolve({
          showNotification: (title, options) => {
            serviceWorkerCalls.push({ title, options });
            return Promise.resolve();
          },
        }),
      },
    },
  );

  emitWithServiceWorker({ id: 7, type: 'info', message: 'Nueva tarea', href: 'router.php?view=tareas' });
  await new Promise((resolve) => setImmediate(resolve));

  assert(constructorCalls === 0, 'Con Service Worker activo no debe invocarse el constructor Notification.');
  assert(serviceWorkerCalls.length === 1, 'El Service Worker debe mostrar el aviso en primer plano.');
  assert(serviceWorkerCalls[0].options.data.href === 'admin.php?view=tareas', 'El click del aviso nativo debe navegar a la URL documental.');

  let fallbackCalls = 0;
  const fallbackNotification = function () {
    fallbackCalls += 1;
  };
  fallbackNotification.permission = 'granted';
  const emitWithoutServiceWorker = buildRuntime({ Notification: fallbackNotification }, {});
  emitWithoutServiceWorker({ id: 8, type: 'info', message: 'Aviso de escritorio' });
  assert(fallbackCalls === 1, 'Sin Service Worker se conserva el fallback de escritorio.');

  console.log('notification_desktop_runtime_test: OK');
}

main().catch((error) => {
  console.error(error.stack || error.message);
  process.exit(1);
});
