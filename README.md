# Katya

A lightweight PHP router

**Tabla de contenidos**

- [Instalación](#instalación)
- [Configuración](#configuración)
    - [Autoload](#autoload)
- [Enrutamiento](#enrutamiento)
    - [Métodos abreviados](#métodos-abreviados)
    - [Controladores](#controladores)
- [Grupos de rutas](#grupos-de-rutas)
- [Comodines](#comodines)
- [Vistas](#vistas)
    - [Inicialización de vistas](#inicialización-de-vistas)
    - [`fetch`: renderizar una plantilla](#fetch-renderizar-una-plantilla)
    - [`extends`, `startSection`, `stopSection` y `yieldSection`: usar layouts](#extends-startsection-stopsection-y-yieldsection-usar-layouts)
    - [`addNamespace`: registrar un directorio con espacio de nombres](#addnamespace-registrar-un-directorio-con-espacio-de-nombres)
    - [`insert`: imprimir una plantilla parcial](#insert-imprimir-una-plantilla-parcial)
    - [`addSharedArgument`: agregar un argumento compartido](#addsharedargument-agregar-un-argumento-compartido)
    - [`addSharedArguments`: agregar varios argumentos compartidos](#addsharedarguments-agregar-varios-argumentos-compartidos)
    - [`setSharedArguments`: reemplazar los argumentos compartidos](#setsharedarguments-reemplazar-los-argumentos-compartidos)
    - [`e`: escapar texto para HTML](#e-escapar-texto-para-html)
    - [`asset`: generar una URL para un recurso](#asset-generar-una-url-para-un-recurso)
- [Request](#request)
- [Response](#response)
    - [Encabezados HTTP](#encabezados-http)
- [Stream](#stream)
- [Emisor SAPI](#emisor-sapi)
- [Sesión](#sesión)
- [Servicios](#servicios)
- [Conexión a la base de datos](#conexión-a-la-base-de-datos)
    - [Conexión mediante una URL de base de datos](#conexión-mediante-una-url-de-base-de-datos)
    - [Uso de un socket Unix](#uso-de-un-socket-unix)
    - [Conexión automática](#conexión-automática)
    - [Operaciones de escritura simplificadas](#operaciones-de-escritura-simplificadas)
        - [Insertar registros](#insertar-registros)
        - [Actualizar registros](#actualizar-registros)
        - [Eliminar registros](#eliminar-registros)
    - [Consultar registros](#consultar-registros)
        - [Ordenamiento y límite](#ordenamiento-y-límite)
    - [Transacciones](#transacciones)
- [Middlewares](#middlewares)
- [Intercambio de recursos de origen cruzado (CORS)](#intercambio-de-recursos-de-origen-cruzado-cors)
- [Manejador de errores](#manejador-de-errores)
- [Funciones auxiliares](#funciones-auxiliares)
- [Pruebas](#pruebas)

## Instalación

Desde la terminal en la raíz del proyecto:

```bash
composer require rguezque/katya-router
```

## Configuración

Para servidor **Apache**, en el directorio del proyecto crea y edita un archivo `.htaccess` con lo siguiente:

```htaccess
<IfModule mod_rewrite.c>
    RewriteEngine On

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Redirect Trailing Slashes If Not A Folder...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    # Handle Front Controller...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
```

Para **Nginx** edita el archivo de configuración de la siguiente forma:

```
server {
    location / {
        try_files $uri $uri/ /index.php;
    }
}
```

Para prueba desde el servidor _inbuilt_ de PHP, dentro del directorio del proyecto ejecuta en la terminal:

```bash
php -S localhost:80
```

Y abre en el navegador web la dirección `http://localhost:80`

### Autoload

Desde la terminal, ubícate dentro del directorio del proyecto y ejecuta:

```bash
composer dump-autoload -o
```

## Enrutamiento

Cada ruta se define con el método `Katya::route`, que recibe 3 argumentos: el método de petición (`GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE` u `OPTIONS`), la ruta y el controlador a ejecutar para dicha ruta. Los controladores reciben un objeto `Request` que contiene los métodos necesarios para manejar una petición (ver [Request](#request)) y deben devolver un `Response` (ver [Response](#response)).

Para iniciar el router se invoca el método `Katya::run` y se le envía un objeto `Request`.

```php
require __DIR__.'/vendor/autoload.php';

use rguezque\{
    HtmlResponse,
    HttpStatus,
    Katya,
    Request,
    Response
};
use rguezque\Exception\{
    RouteNotFoundException,
    UnsupportedRequestMethodException
};
use UnexpectedValueException;

$router = new Katya;

$router->route(Katya::GET, '/', function(Request $request) {
    return new Response('hola mundo!');
});

try {
    $response = $router->run(Request::fromGlobals());
} catch(RouteNotFoundException $e) {
    $message = sprintf('<h1>Not Found</h1><p>%s</p>', $e->getMessage());
    $response = new Response($message, HttpStatus::HTTP_NOT_FOUND);
} catch(UnsupportedRequestMethodException $e) {
    $message = sprintf('<h1>Not Allowed</h1><p>%s</p>', $e->getMessage());
    $response = $new Response($message, HttpStatus::HTTP_METHOD_NOT_ALLOWED);
} catch(UnexpectedValueException $e) {
    $message = sprintf('<h1>Not Allowed</h1><p>%s</p>', $e->getMessage());
    $response = $new Response($message, HttpStatus::HTTP_METHOD_NOT_ALLOWED);
}

(new SapiEmitter)->emit($response);
```

El constructor acepta tres parámetros opcionales: `basepath`, `services` y `container_resolver`. El `basepath` es un prefijo global que se aplica a cada ruta. Si se omite, se detecta a partir del directorio de `$_SERVER['SCRIPT_NAME']`. Especifícalo cuando el prefijo público difiera del directorio del script (por ejemplo, detrás de un proxy); utiliza `/` para no aplicar ningún prefijo.

```php
$katya = new Katya('/nombre_directorio_base');
```

Las rutas literales tienen prioridad sobre las rutas con comodines para el mismo método. Entre rutas con comodines se usa el orden de registro. Las rutas literales se buscan por índice; las rutas con comodines se prueban en orden.

El router puede lanzar `RouteNotFoundException` cuando no se encuentra una ruta, `UnsupportedRequestMethodException` cuando el método de petición no está soportado, `UnexpectedValueException` cuando el controlador no devuelve un `Response` o el resolver no devuelve un objeto, y `DuplicityException` si se registran rutas duplicadas con el mismo método y ruta. La validación de duplicados ocurre al ejecutar `run`. Utiliza bloques `try-catch` para atraparlas y manejar el `Response` apropiado.

Al registrar un patrón inválido se lanza `InvalidArgumentException`; si PCRE falla durante una búsqueda, se lanza `RuntimeException`. Si falla la definición de un grupo, el router descarta las rutas y grupos que esa definición haya agregado para permitir un reintento; no revierte efectos externos de la closure.

**Detener el router**

En cualquier momento se puede detener el router, ya sea desde un middleware o desde un controlador. Para esto utiliza el método estático `Katya::halt` el cual recibe como argumento un objeto `Response`. Este método interrumpe el flujo de procesos del router lanzando una excepción `HaltException`. En el bloque `try-catch` atrapa esta excepción y recupera el `Response` para enviarlo al cliente.

```php
require __DIR__.'/vendor/autoload.php';

use rguezque\{
    HtmlResponse,
    HttpStatus,
    Katya,
    Request,
    Response,
    SapiEmitter,
};
use rguezque\Exception\{
    RouteNotFoundException,
    UnsupportedRequestMethodException
};
use UnexpectedValueException;

$router = new Katya;

$router->route(Katya::GET, '/', function(Request $request) {
    $response = new Response('Router detenido');
    Katya::halt($response);
});

try {
    $response = $router->run(Request::fromGlobals());
} catch(RouteNotFoundException $e) {
    $message = sprintf('<h1>Not Found</h1><p>%s</p>', $e->getMessage());
    $response = new HtmlResponse($message, HttpStatus::HTTP_NOT_FOUND);
} catch(UnsupportedRequestMethodException $e) {
    $message = sprintf('<h1>Not Allowed</h1><p>%s</p>', $e->getMessage());
    $response = new HtmlResponse($message, HttpStatus::HTTP_METHOD_NOT_ALLOWED);
} catch(UnexpectedValueException $e) {
    $message = sprintf('<h1>Invalid Argument</h1><p>%s</p>', $e->getMessage());
    $response = new HtmlResponse($message, HttpStatus::HTTP_UNSUPPORTED_MEDIA_TYPE);
} catch(HaltException $e) {
    $response = $e->getResponse();
}

(new SapiEmitter)->emit($response);
```

### Métodos abreviados

Los atajos `Katya::get`, `Katya::head`, `Katya::post`, `Katya::put`, `Katya::patch`, `Katya::delete` y `Katya::options` sirven respectivamente para agregar rutas de tipo `GET`, `HEAD`, `POST`, `PUT`, `PATCH`, `DELETE` y `OPTIONS` al router.

```php
$katya = new Katya;
$katya->get('/', function(Request $request) {
    return new Response('Hello')
});

$katya->post('/', function(Request $request) {
    $data = [
        'name' => 'John',
        'lastname' => 'Doe'
    ];

    return new JsonResponse($data);
});
```

### Controladores

Los controladores pueden ser: una función anónima, un método estático o un método de un objeto. Para un método de instancia también se puede registrar `[Clase::class, 'método']`.

```php
// Usando una función anónima
$katya->get('/user', function(Request $request) {
    //...
});

// Usando un método estático
$katya->get('/greeting', ['App\Controller\GreetingController', 'showAction']);

// Usando un método de instancia por nombre de clase
use App\Controller\UserController;
$katya->get('/user', [UserController::class, 'showProfileAction']);
$katya->get('/user/permissions', [UserController::class, 'showPermissionsAction']);

// Usando un método de un objeto ya instanciado
$user = new App\Controller\UserController();
$katya->get('/user/profile', [$user, 'showProfileAction']);
```

Para obtener controladores desde un contenedor, proporciona una closure que reciba el nombre de la clase y devuelva una instancia:

```php
$katya = new Katya(
    container_resolver: static fn(string $class): object => $container->get($class)
);
$katya->get('/user', [UserController::class, 'showProfileAction']);
```

También puedes asignar o reemplazar el resolver después de crear el router:

```php
$katya->setContainerResolver(
    static fn(string $class): object => $container->get($class)
);
```

El _resolver_ se ejecuta cuando se invoca un controlador registrado como `[Clase::class, 'método']`, incluso si el método es estático. No se ejecuta si un middleware interrumpe la petición, ni para funciones u objetos ya instanciados. Sin _resolver_, se crea una instancia sin argumentos de constructor para los métodos de instancia; los métodos estáticos se ejecutan directamente. Las excepciones del _resolver_ o del constructor se propagan; si el _resolver_ no devuelve un objeto, se lanza `UnexpectedValueException`.

> [!TIP]
> Nombra las clases con el sufijo `Controller` y los métodos con el sufijo `Action` para identificarlos mejor.

## Grupos de rutas

Para crear grupos de rutas bajo un mismo prefijo se utiliza `Katya::group`; recibe 2 argumentos, el prefijo de ruta y una función anónima que recibe un objeto `Group` con el cual se definen las rutas del grupo.

```php
// Se generan las rutas "/foo/bar" y "/foo/baz"
$katya->group('/foo', function(Group $group) {
    $group->get('/bar', function(Request $request) {
        return new Response(' Hello foobar');
    });

    $group->get('/baz', function(Request $request, Services $service) {
        // Registrado previamente como un servicio
        $template = $service->view->fetch('welcome');
        return new HtmlResponse($template);
    });
});
```

## Comodines

Los _wildcards_ son parámetros definidos en la ruta. El router busca las coincidencias de acuerdo a la petición y los envía como atributos al controlador de ruta a través del objeto `Request`. Se pueden recuperar individualmente con `getAttribute` o en conjunto con `getAttributes`, que devuelve por default un objeto `Parameters` donde cada clave se corresponde con el mismo nombre de los _wildcards_. El argumento por default de este método es `Request::PARAMS_ASSOC`, que indica que el _array_ de atributos tiene índices nombrados correspondientes a los _wildcards_ y no numéricos.

Los _wildcards_ permiten la definición de `regex` opcionales para hacer más estrictas las rutas.
Los nombres deben comenzar con una letra ASCII o `_`, contener solo letras ASCII, números o `_` y tener como máximo 32 caracteres. Las expresiones pueden incluir cuantificadores como `\d{2,4}`; se validan al registrar la ruta.

El router separa la URI en segmentos antes de decodificarlos. Una barra codificada (`%2F`) permanece dentro de su segmento durante la búsqueda y se entrega como `/` en el parámetro, sin doble decodificación. El servidor web o proxy puede rechazar barras codificadas antes de que lleguen a PHP. Al evaluar restricciones regex, las barras y los signos de porcentaje dentro de un segmento se representan como `%2F` y `%25`, respectivamente; los demás caracteres se decodifican antes de la coincidencia.

Valida los parámetros antes de usarlos como rutas de archivos o identificadores: un parámetro puede contener una barra decodificada.

```php
// Si `edad` no es un número entero, arrojará una excepción `RouteNotFoundException`
$katya->get('/hola/{nombre}/{edad: \d+}', function(Request $request) {
    // getAttributes filtra los atributos y devuelve un objeto Parameters.
    // Usa $request->getAttributes(Request::PARAMS_BOTH) para devolver el array sin filtrar.
    $attributes = $request->getAttributes();
    return new JsonResponse(['nombre' => $attributes->get('nombre'), 'edad' => $attributes->get('edad')]);
});
```

El objeto `Parameters` tiene los siguientes métodos:

- `get(string $key, mixed $default = null)`: Devuelve un parámetro por nombre o el valor default especificado, si no existe.
- `set(string $key, mixed $value)`: Agrega o sobrescribe un parámetro.
- `all()`: Devuelve todo el array de parámetros.
- `has(string $key)`: Devuelve `true` si un parámetro existe, `false` en caso contrario.
- `valid(string $key)`: Devuelve `true` si un parámetro existe y si no es `null` y no está vacío; `false` en caso contrario.
- `remove(string $key)`: Elimina un parámetro por nombre.
- `clear()`: Elimina todos los parámetros.
- `keys()`: Devuelve una lista con los nombres de todos los parámetros.
- `gettype(string $key)`: Devuelve el tipo de dato o nombre de objeto de un parámetro.

Las expresiones regulares solo se interpretan dentro de comodines nombrados; el resto de la ruta es literal. Para recuperar las capturas numéricas usa `Request::PARAMS_NUM`, o `Request::PARAMS_BOTH` para obtener tanto las nombradas como las numéricas.

## Vistas

Las vistas contienen las plantillas que se renderizan para generar la respuesta HTML. Los archivos de plantilla deben terminar en `.view.php`.

### Inicialización de vistas

```php
use rguezque\ViewEngine;

$view = new ViewEngine(__DIR__.'/views/templates');

$services = new Services();
$services->register('view', static function (): ViewEngine {
    return new ViewEngine(__DIR__.'/views/templates');
});
$router->setServices($services);
```

### `fetch`: renderizar una plantilla

`fetch(string $view, array $data = [])` renderiza la plantilla y devuelve su contenido como una cadena, por ejemplo, para usarlo en un `HtmlResponse`. El nombre puede incluir u omitir el sufijo `.view.php`; `$data` contiene las variables disponibles en la plantilla.

Las plantillas deben estar dentro del directorio configurado para el namespace correspondiente; las rutas y enlaces simbólicos que apunten fuera de él se rechazan.

Durante un `fetch` de nivel superior, las rutas de plantillas ya resueltas se reutilizan en renderizaciones anidadas, como parciales repetidas. La caché se descarta al terminar ese `fetch`, por lo que los cambios, eliminaciones y enlaces simbólicos se vuelven a comprobar en la siguiente renderización.

```php
$router->get('/home', function (Request $request, Services $services): Response {
    $view = $services->view();
    $template = $view->fetch('menu', [
        'home' => '/',
        'about' => '/about-us',
        'contact' => '/contact-us',
    ]);

    return new HtmlResponse($template);
});
```

La plantilla recibe esos valores como variables:

```php
<!-- menu.view.php -->
<nav>
    <a href="<?= $home ?>">Home</a>
    <a href="<?= $about ?>">About</a>
    <a href="<?= $contact ?>">Contact</a>
</nav>
```

### `extends`, `startSection`, `stopSection` y `yieldSection`: usar layouts

Una vista puede seleccionar un layout con `extends(string $template)` e insertar su contenido en secciones. En la vista, `startSection(string $name)` y `stopSection()` delimitan cada sección; el layout la imprime con `yieldSection(string $name, string $default = '')`. Si la vista no define una sección, se muestra el contenido predeterminado.

Al usar un layout, el resultado de la vista se reemplaza por el del layout; coloca en secciones todo el contenido de la vista que quieras conservar. El layout recibe los mismos datos que `fetch`. Los nombres de layout y sección no pueden estar vacíos, y las dependencias circulares entre layouts generan una `InvalidArgumentException`.

Cada renderización, incluida una parcial invocada con `insert`, resuelve sus propios layouts y secciones sin modificar los de la vista que la llamó. Las secciones y los búferes de salida abiertos por una plantilla deben cerrarse antes de que termine; de lo contrario se genera una `InvalidArgumentException`.

```php
<!-- page.view.php -->
<?php $this->extends('layouts/main'); ?>
<?php $this->startSection('title'); ?>Inicio<?php $this->stopSection(); ?>
<?php $this->startSection('content'); ?>
    <h1>Bienvenido, <?= $this->e($name) ?></h1>
<?php $this->stopSection(); ?>
```

```php
<!-- layouts/main.view.php -->
<!doctype html>
<html>
    <head><title><?= $this->yieldSection('title', 'Mi sitio') ?></title></head>
    <body>
        <header>Cabecera compartida</header>
        <main><?= $this->yieldSection('content') ?></main>
        <footer>Pie de página compartido</footer>
    </body>
</html>
```

### `addNamespace`: registrar un directorio con espacio de nombres

`addNamespace(string $namespace, string $dir_path)` registra un directorio adicional de plantillas. Para renderizar una plantilla de ese directorio, antepón el namespace y `::` al nombre. El sufijo `.view.php` sigue siendo opcional.

```php
$view->addNamespace('admin', __DIR__.'/views/admin');
$template = $view->fetch('admin::dashboard');
```

### `insert`: imprimir una plantilla parcial

`insert(string $partial, array $data = [])` renderiza una plantilla parcial e imprime su contenido en el punto de invocación. No devuelve una cadena como `fetch`; se puede proporcionar `$data` para pasar variables a la parcial. También acepta plantillas registradas con namespace.

```php
<!-- home.view.php -->
<main>
    <?php $this->insert('sidebar', ['items' => ['Dashboard', 'Profile']]); ?>
</main>
```

La plantilla parcial puede usar los datos recibidos:

```php
<!-- sidebar.view.php -->
<aside>
    <?php foreach ($items as $item): ?>
        <p><?= $this->e($item) ?></p>
    <?php endforeach; ?>
</aside>
```

### `addSharedArgument`: agregar un argumento compartido

`addSharedArgument(string $key, mixed $value)` agrega o reemplaza un argumento compartido por nombre. Los argumentos compartidos se proporcionan a las plantillas renderizadas por esa instancia de `ViewEngine` y pueden ser sobrescritos para una renderización concreta por los valores de `$data` de `fetch`.

### `addSharedArguments`: agregar varios argumentos compartidos

`addSharedArguments(array $data)` combina los argumentos del array asociativo con los argumentos compartidos existentes. Si una clave ya existe, el nuevo valor la reemplaza.

### `setSharedArguments`: reemplazar los argumentos compartidos

`setSharedArguments(array $data)` reemplaza el conjunto completo de argumentos compartidos. `addSharedArguments` y `setSharedArguments` esperan un array asociativo; `setSharedArguments([])` elimina todos los argumentos compartidos y `addSharedArguments([])` no cambia ninguno.

Los tres métodos devuelven la instancia de `ViewEngine`, así que permiten encadenamiento:

```php
$view
    ->addSharedArgument('site_name', 'Mi sitio')
    ->addSharedArguments([
        'support_email' => 'ayuda@example.com',
        'year' => date('Y'),
    ]);

// Para reemplazar el conjunto completo de argumentos compartidos:
$view->setSharedArguments(['site_name' => 'Mi sitio']);
```

### `e`: escapar texto para HTML

`e(?string $string)` escapa caracteres especiales y comillas para que un valor se pueda imprimir como texto en HTML. Si recibe `null`, devuelve una cadena vacía. Úsalo con datos variables para evitar que se interpreten como marcado HTML.

```php
<h1><?= $this->e($page_title) ?></h1>
```

Las plantillas no escapan automáticamente sus variables; aplica `e` a los valores no confiables antes de imprimirlos.

### `asset`: generar una URL para un recurso

`asset(string $path)` busca el archivo bajo `DOCUMENT_ROOT` y devuelve su URL desde la raíz del sitio. Agrega la fecha de modificación como parámetro `v` para invalidar la caché del navegador cuando cambia el archivo. Si no encuentra el archivo o no está configurado `DOCUMENT_ROOT`, lanza `FileNotFoundException`.

```php
<link rel="stylesheet" href="<?= $this->e($this->asset('static/main.css')) ?>">
<script src="<?= $this->e($this->asset('static/app.js')) ?>"></script>
```

Los argumentos compartidos deben configurarse antes de renderizar las plantillas que los usarán. `fetch` devuelve el contenido renderizado en ese momento; los cambios posteriores a los argumentos no modifican la cadena ya devuelta.

## Request

Los métodos de la clase `Request` que empiezan con `get` devuelven un objeto `Parameters`, excepto `getAttribute`, que devuelve el valor individual, y `getAttributes`, cuyo tipo de retorno depende del filtro especificado.

- `fromGlobals()`: Crea un objeto `Request` con las variables globales PHP.
- `getQuery()`: Devuelve el array de parámetros `$_GET`.
- `getParsedBody()`: Devuelve el array de parámetros `$_POST`.
- `getBody()`: Devuelve el _stream_ `php://input` encapsulado en un objeto `Stream`.
- `getServer()`: Devuelve el array de parámetros `$_SERVER`.
- `getCookies()`: Devuelve el array de parámetros `$_COOKIE`.
- `getFiles()`: Devuelve el array de parámetros `$_FILES`.
- `getAttribute(string $name, mixed $default = null)`: Devuelve el valor de un atributo nombrado de la ruta o el valor por defecto si no existe.
- `getAttributes(Request::PARAMS_ASSOC)`: Devuelve los atributos nombrados de una ruta solicitada. Dependiendo de la definición de los _wildcards_ de una ruta, se puede especificar el formato de datos a devolver (Ver [Wildcards](#wildcards)).
- `getAllHeaders()`: Devuelve todos los encabezados HTTP recibidos en la actual petición.
- `getHeaderLine(string $name, ?string $default = null)`: Devuelve el contenido de una cabecera HTTP específica.
- `getUri()`: Devuelve un objeto `Uri` que representa la URL de la petición actual.
- `withAddedHeader(string $name, string $value)`: Devuelve un objeto `Request` clonado con la cabecera especificada añadida.
- `withQuery(array $query)`: Devuelve un objeto `Request` clonado con los nuevos valores `$_GET`.
- `withBody(array $body)`: Devuelve un objeto `Request` clonado con los nuevos valores `$_POST`.
- `withServer(array $server)`: Devuelve un objeto `Request` clonado con los nuevos valores `$_SERVER`.
- `withCookies(array $cookies)`: Devuelve un objeto `Request` clonado con los nuevos valores `$_COOKIE`.
- `withFiles(array $files)`: Devuelve un objeto `Request` clonado con los nuevos valores `$_FILES`.
- `withAttribute(array $attributes)`: Devuelve un objeto `Request` clonado con los nuevos atributos de la ruta.
- `withAddedAttributes(array $attributes)`: Devuelve un objeto `Request` clonado con atributos añadidos a los atributos existentes.
- `buildQuery(string $uri, array $params)`: Genera y devuelve una cadena de petición `GET` en una URI.

## Response

Métodos de la clase `Response`.

- `clear()`: Limpia los valores del `Response`.
- `setStatusCode(int $code)`: Asigna un código númerico de estatus HTTP.
- `getStatusCode()`: Devuelve el actual código de estatus HTTP.
- `headers`: Atributo público de tipo `HttpHeaders`. Contiene métodos para agregar encabezados HTTP al `Response`.
- `body`: Atributo público de tipo `Stream`. Contiene métodos para agregar contenido al cuerpo del `Response`.

```php
$response = new \rguezque\Response();
$response->headers->set('Content-Type', 'text/html');
$response->body->write('Not Found. The request URL do not match any route.');
$response->setStatusCode(\rguezque\HttpStatus::HTTP_NOT_FOUND);
```

Si se proporciona contenido al crear la respuesta, el puntero queda al final y se puede agregar contenido. Antes de leer el cuerpo completo con `getContents()` o convertirlo a cadena, llama a `rewind()`:

```php
$response = new \rguezque\Response('Hola');
$response->body->write(' mundo');
$response->body->rewind();
$contenido = $response->body->getContents(); // 'Hola mundo'
```

Después de leer o mover el puntero, usa `seek(0, SEEK_END)` antes de agregar más contenido sin sobrescribir el existente. El emisor hace `rewind()` automáticamente antes de enviar el cuerpo.

> [!TIP]
> Utiliza `JsonResponse` para devolver datos de una API en formato `JSON` , `HtmlResponse` para devolver contenido `html` (vistas) y `RedirectResponse` para redirecciones.

### Encabezados HTTP

Métodos de la clase:

- `set(string $key, string $value)`: Agrega un encabezado HTTP.
- `get(string $key, ?string $default = null)`: Devuelve un encabezado por nombre.
- `remove(string $key)`: Elimina un encabezado por nombre.
- `clear()`: Elimina todos los encabezados.
- `all()`: Devuelve todos los encabezados en un _array_.
- `has(string $key)`: Devuelve `true` si un encabezado existe, `false` en caso contrario.

## Stream

Su función es proporcionar un contenedor orientado a objetos para manipular los recursos de flujos (streams) en PHP, abstrayendo operaciones de lectura, escritura y posicionamiento de datos como archivos, memoria o entradas de red (HTTP).

Dependiendo de si lo usas en una Request o una Response, la funcionalidad varía:

1. **En un Request (Petición)**

    Sirve para leer los datos enviados por el cliente (ej. payloads JSON de una API). Encapsula el _stream_ `php://input`.
    - `$request->getBody()->getContents()`: Devuelve todo el contenido del cuerpo en un string.
    - `$request->getBody()->rewind()`: Vuelve al inicio del flujo si necesitas leerlo varias veces.

2. **En un Response (Respuesta)**

    Sirve para construir el contenido que enviarás de vuelta al cliente. Encapsula un _stream_ `php://temp` que puede pasar a disco.
    - `$response->body->write("contenido")`: Escribe desde la posición actual del puntero; comprueba el número de bytes escritos.

Los métodos de esta clase son:

- `write(string $string)`: Escribe contenido y retorna los bytes escritos, que pueden ser menos de los solicitados, o `false` en error.
- `writeAll(string $string)`: Escribe todo el contenido y devuelve el número de bytes; lanza `RuntimeException` si falla o no puede avanzar. Puede haber escrito parte del contenido antes del error; para streams no bloqueantes, el mensaje indica cuántos bytes se escribieron.
- `read(int $length)`: Lee el _stream_.
- `getContents()`: Recupera el contenido _string_ restante del _stream_ desde la posición actual del puntero.
- `detach()`: Libera y devuelve el flujo actual.
- `getSize()`: Devuelve el tamaño en bytes para archivos regulares y streams de memoria, o `null` cuando no está disponible, por ejemplo, para sockets.
- `tell()`: Devuelve la posición actual del puntero de lectura/escritura del _stream_.
- `eof()`: Devuelve `true` si el puntero del _stream_ está al final del archivo; `false` en caso contrario.
- `seek(int $offset, int $whence = SEEK_SET)`: Establece el indicador de posición del archivo referenciado por el _stream_. La nueva posición, medida en bytes desde el principio del archivo, se obtiene sumando el desplazamiento a la posición especificada por consiguiente.
- `rewind()`: Rebobina el puntero del _stream_ al inicio.
- `close()`: Cierra el flujo contra escritura.

`getContents()` y la conversión a cadena cargan el contenido restante completo en memoria. Para flujos grandes usa `read()` en bloques y procesa cada bloque antes de leer el siguiente; en streams no bloqueantes una lectura vacía no siempre indica el final.

Un `Stream` no se puede clonar: es propietario del recurso y lo cierra al destruirse, salvo que se haya llamado a `detach()`.

## Emisor SAPI

Emite el `Response` con el método estático `SapiEmitter::emit`.

```php
$response = $router->run(Request::fromGlobals());
(new SapiEmitter)->emit($response);
```

Para más control utiliza `try-catch`:

```php
try {
    $response = $app->run(Request::fromGlobals());
} catch(UnexpectedValueException $e) {
    $response = new Response('el controlador retorno un resultado no válido', HttpStatus::HTTP_EXPECTATION_FAILED);
} catch(UnsupportedRequestMethodException $e) {
    $response = new Response('Método de petición no permitido', HttpStatus::HTTP_METHOD_NOT_ALLOWED);
} catch(RouteNotFoundException $e) {
    $response = new Response('Ruta no encontrada', HttpStatus::HTTP_NOT_FOUND);
}

(new SapiEmitter)->emit($response);
```

## Sesión

La clase `Session` administra variables de `$_SESSION` agrupadas por _namespace_. Cada llamada a `Session::withNamespace()` crea o recupera una instancia para ese _namespace_ en el proceso actual.

- `configure(?string $session_name = null, array $start_options = [])`: Configura el nombre y las opciones de la sesión antes de iniciarla. Las opciones recibidas sobrescriben las predeterminadas; las opciones predeterminadas incluyen modo estricto, cookie `HttpOnly`, `SameSite=Strict` y `Secure` cuando PHP detecta HTTPS. No se permite activar `read_and_close`, pues impediría persistir las escrituras.
- `withNamespace(string $namespace)`: Crea o recupera la instancia de `Session` asociada al _namespace_.
- `withDefault()`: Crea o recupera la instancia del _namespace_ predeterminado (`app`).
- `hasInstance(string $namespace)`: Devuelve `true` si hay una instancia registrada para ese _namespace_ en el proceso actual. No comprueba si existen datos guardados en `$_SESSION`.
- `exists(string $namespace)`: Alias obsoleto de `hasInstance()`.
- `start()`: Inicia o retoma la sesión.
- `started()`: Devuelve `true` si la sesión está activa.
- `disabled()`: Devuelve `true` si las sesiones están deshabilitadas en PHP.
- `regenerateId(bool $delete_old_session = true)`: Regenera el ID de la sesión activa; lanza una excepción si no está activa.
- `getNamespace()`: Devuelve el _namespace_ de esta instancia.
- `set(string $key, mixed $value)`: Crea o sobrescribe una variable de sesión.
- `get(string $key, mixed $default = null)`: Devuelve una variable de sesión; si no existe, devuelve el valor predeterminado.
- `all()`: Devuelve un array con las variables del _namespace_ actual.
- `has(string $key)`: Devuelve `true` si existe la variable de sesión, incluso si su valor es `null`.
- `valid(string $key)`: Devuelve `true` si la variable existe y su valor no es vacío según PHP (`null`, `''`, `false`, `0`, `'0'` y `[]` se consideran vacíos).
- `remove(string $key)`: Elimina una variable de sesión.
- `clear()`: Elimina todas las variables del _namespace_ actual.
- `save()`: Guarda los datos de sesión y cierra la sesión activa, liberando el bloqueo. Lanza una excepción si PHP indica que el cierre falló. Los errores del almacenamiento también pueden notificarse mediante advertencias de PHP.
- `destroy()`: Destruye la sesión y, si PHP usa cookies para sesiones, intenta eliminar la cookie. Devuelve `false` si no hay una sesión activa o si falla la destrucción de la sesión o de la cookie.

```php
Session::configure('AppSession', [
    'cookie_lifetime' => 3600,
    'cookie_secure' => true, // Para producción con HTTPS, incluso detrás de un proxy.
]);

$session = Session::withNamespace('my_custom_namespace');
$session->set('nombre', 'Juan');
$session->set('edad', 30);
$session->get('nombre');
```

Detrás de un proxy que termina TLS, PHP puede no detectar HTTPS automáticamente. Configura `cookie_secure` explícitamente según el despliegue; la clase no confía en cabeceras enviadas por el cliente. Si ya hay una sesión activa antes de usar la clase, se utiliza la configuración con la que se inició. Un _namespace_ existente que no sea un array provoca una excepción, en lugar de tratarse como vacío.

## Servicios

La clase `Services` sirve para registrar servicios que se utilizarán en todo el proyecto. Con el método `Services::register` agregamos un servicio, este recibe 2 parámetros, un nombre y una función anónima. Para quitar un servicio `Services::unregister` recibe el nombre del servicio (o servicios, separados por coma) a eliminar.

Para asignarlos al router se envía el objeto `Services` mediante el parámetro `services` del constructor o el método `Katya::setServices`. Cada controlador recibirá como segundo argumento la instancia de `Services`, también cuando se resuelva desde un contenedor. Un servicio es invocado como si fuera un método más de la clase o bien como si fuera un atributo en contexto de objeto.

```php
$router = new Katya(services: $services);
```

Todas las rutas y grupos reciben la misma colección de servicios. La colección no limita el acceso a un subconjunto por ruta.

Los nombres deben ser cadenas UTF-8 no vacías, sin espacios en blanco y que no se conviertan en claves enteras de PHP. No pueden coincidir con métodos de `Services`, independientemente de las mayúsculas.

Para verificar si un servicio está registrado se usa `Services::has` o `isset($services->nombre)`; ninguno ejecuta su closure, incluso si esta devuelve `null`. `Services::names` devuelve los nombres registrados.

Las closures se ejecutan en cada acceso; no se crean servicios que no se utilicen. Si un servicio costoso debe reutilizarse, puede conservarse dentro de la closure, como en el ejemplo. En procesos de larga duración, evita compartir así datos específicos de una petición.

```php
require __DIR__.'/vendor/autoload.php';

use rguezque\{Group, Katya, Request, HtmlResponse, Services, ViewEngine};

$router = new Katya;
$services = new Services;

// Ejemplo de registro eficiente de un servicio
$services->register('view', static function() {
    static $view = null;
    if ($view === null) {
        $view = new ViewEngine(__DIR__.'/views');
    }
    return $view;
});
$services->register('is_pair', function(int $number) {
    return $number % 2 == 0;
});

$router->setServices($services);

$router->get('/', function(Request $request, Services $service) {
    $view = $service->view(); // o bien en contexto de objeto: $service->view
    return new HtmlResponse($view->fetch('home.php'));
});
```

## Conexión a la base de datos

La clase `Connection` proporciona el medio para crear conexiones a MySQL a través del driver `PDO` o la clase `mysqli`. El método estático `Connection::create` funciona como un _factory_, y crea nuevas instancias de conexión devolviendo un objeto `ConnectionInterface`. Los valores posibles para el `driver` de conexión son: `pdomysql` o `mysqli`.

```php
use rguezque\Database\Connection;

$db = Connection::create([
    'driver' => 'pdomysql',
    'host' => 'localhost',
    'port' => 3306,
    'user' => 'root',
    'pass' => 'mypassword',
    'dbname' => 'mydatabase'
    'charset' => 'utf8mb4'
]);
```

> [!NOTE]
> Para el caso de conexiones con `PDO`, si se utiliza un _unix socket_ define el parámetro `unix_socket` que por lo regular en Linux es `/var/run/mysqld/mysqld.sock` o en el caso de XAMPP es `/opt/lampp/var/mysql/mysql.sock`; los parámetros `host` y `port` serán ignorados aunque hayan sido definidos.
>
> Para conexiones con `mysqli` si se define el parámetro `unix_socket` el valor de `host` debe ser `localhost`.

### Conexión mediante una URL de base de datos

Otra alternativa es usar una _database URL_ como parámetro de conexión, a través del método `DsnParser::parse`; este recibe una URL y la procesa para ser enviada a `Connection::create` de la siguiente forma:

```php
use rguezque\Database\Connection;
use rguezque\Database\DsnParser;

// Con mysqli
// 'mysqli://root:mypassword@127.0.0.1/mydatabase?charset=utf8'
// Con PDO
$params = (new DsnParser())->parse('pdomysql://root:mypassword@127.0.0.1:3456/mydatabase?charset=utf8');
$db = Connection::create($params);
```

Las opciones específicas del driver se configuran al construir el parser. Se añaden al arreglo devuelto en la clave `options`:

```php
use PDO;

$parser = new DsnParser(options: [
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$params = $parser->parse('pdomysql://root:mypassword@127.0.0.1/mydatabase');
$db = Connection::create($params);
```

Cada instancia de `DsnParser` procesa un solo URL: la primera llamada a `parse` guarda los parámetros y las llamadas posteriores devuelven ese mismo resultado, sin procesar el URL recibido. Crea otra instancia para parsear un URL diferente. Las opciones también deben definirse antes de parsear.

Esto devolverá:

```php
[
    'driver' => 'pdomysql',
    'user' => 'root',
    'password' => 'mypassword',
    'host' => '127.0.0.1',
    'port' => 3456, // Valor default 3306 si no se especifica en la URL
    'db_name' => 'mydatabase',
    'charset' => 'utf8' // Valor default utf8mb4 si no se especifica
]
```

### Uso de un socket Unix

Si se define un _unix socket_ se le da prioridad en la conexión. Para conectarse especificando **parámetros** de conexión se hace de la siguiente forma:

```php
$params = [
    'driver' => 'pdomysql',
    'user' => 'root',
    'password' => 'mypassword',
    'db_name' => 'mydatabase',
    'unix_socket' => '/var/run/mysqld/mysqld.sock',
    'charset' => 'utf8'
];

$db = Connection::create($params);
```

Los parámetros `host` y `port` pueden ser omitidos ya que al normalizarse antes de la conexión son asignados por default como `localhost` y `3306` por default.

Para el caso de `PDO` estos son ignorados completamente aunque se definan en los parámetros o variables de entorno ya que se le da prioridad al parámetro `"unix_socket"`. En el caso de `mysqli` que si necesita especificar el _host_ como `localhost` funciona bien dejar que se asignen por default.

Utilizando una URL, el puerto puede ser omitido. Pero recordando el caso especial de `mysqli`, se debe especificar estrictamente el _host_ como `localhost`, además de que no puede omitirse o lanzará un `InvalidArgumentException` por la URL mal formada:

```php
$url = getenv('DB_URL') ?: 'mysqli://admin_user:bar123@localhost/mydatabase?unix_socket=/var/run/mysqld/mysqld.sock&charset=utf8mb4';
$dsn = (new DsnParser)->parse($url);
$db = Connection::create($params);
```

### Conexión automática

Si solo necesitas una conexión, el método estático `Connection::autoConnect` crea y devuelve una conexión singleton tomando automáticamente los parámetros definidos en un archivo `.env`.

```php
use rguezque\Database\Connection;

$db = Connection::autoConnect();
```

Las variables en el archivo `.env` debería verse así:

```
DB_DRIVER="mysqli"
DB_NAME="mydatabase"
DB_HOST="127.0.0.1"
DB_PORT=3306
DB_USER="root"
DB_PASS="mypassword"
DB_CHARSET="utf8mb4"
```

Se pueden definir opciones de conexión de manera directa, ya que por su naturaleza de _array_ no se pueden definir en el `.env`.

```php
// Para este caso se utiliza PDO, definido previamente en la variable DB_DRIVER en el .env
$db = rguezque\Database\Connection::autoConnect([
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false, // Valor predeterminado; actívalo solo si necesitas compatibilidad.
])

// Ejemplo con mysqli
$db = rguezque\Database\Connection::autoConnect([
    MYSQLI_OPT_CONNECT_TIMEOUT => 30
])
```

O bien se puede configurar previamente asignando directamente un objeto `ConnectionInterface` con el método estático `Connection::setAutoConnection`. Limpia esta conexión con `Connection::resetAutoConnection`.

> [!NOTE]
> Se debe usar alguna librería que permita procesar la variables almacenadas en `.env` y cargarlas en las variables `$_ENV`. La más usual es `vlucas/phpdotenv`.

### Operaciones de escritura simplificadas

Las conexiones creadas con `Connection::create` o `Connection::autoConnect` incluyen los métodos `insert`, `update` y `delete`. Reciben datos y criterios como arreglos asociativos, preparan la consulta y devuelven el número de filas afectadas:

```php
$db = Connection::autoConnect();
```

#### Insertar registros

`insert` recibe el nombre de la tabla, un arreglo con columnas y valores y, opcionalmente, un arreglo con tipos de parámetros:

```php
$inserted = $db->insert('users', [
    'name' => 'Ana',
    'email' => 'ana@example.com',
]);
```

#### Actualizar registros

`update` recibe el nombre de la tabla, los datos nuevos, los criterios de búsqueda y, opcionalmente, los tipos de parámetros. Los criterios se combinan con `AND`; un valor `null` busca columnas con `IS NULL`.

```php
$updated = $db->update(
    'users',
    ['email' => 'ana.nueva@example.com'],
    ['id' => 42]
);
```

#### Eliminar registros

`delete` recibe el nombre de la tabla, los criterios de búsqueda y, opcionalmente, los tipos de parámetros:

```php
$deleted = $db->delete('users', ['id' => 42]);
```

El arreglo opcional de tipos usa el nombre de la columna como clave. Para PDO se pueden usar constantes como `PDO::PARAM_INT`; para MySQLi, las constantes de `MysqliConnection`, por ejemplo `MysqliConnection::PARAM_INT` o `MysqliConnection::PARAM_BOOL`. Si no se indican, los tipos se infieren del valor.

> [!WARNING]
> Si `criteria` está vacío, `update` afecta todas las filas de la tabla y `delete` las elimina todas. Proporciona criterios cuando quieras limitar la operación a ciertos registros.

### Consultar registros

`select` está disponible para conexiones PDO y MySQLi y devuelve una lista de filas como arreglos asociativos, o un arreglo vacío si no hay coincidencias:

```php
select(string $table, array $columns = [], array $criteria = [], array $types = [], array $options = []): array
```

- `table`: nombre de la tabla.
- `columns`: lista de columnas a devolver; si está vacía, se seleccionan todas.
- `criteria`: columnas y valores para filtrar. Se comparan por igualdad y se combinan con `AND`; `null` se compara con `IS NULL`. Si está vacío, no se filtran las filas.
- `types`: tipos opcionales de los valores de `criteria`, identificados por nombre de columna. Si se omiten, se infieren del valor.
- `options`: opciones de ordenamiento y límite descritas más abajo.

```php
// Con PDO
$users = $db->select('users', ['id', 'name'], ['active' => true], ['active' => PDO::PARAM_BOOL]);

// Con MySQLi
$users = $db->select('users', ['id', 'name'], ['active' => true], [
    'active' => rguezque\Database\MysqliConnection::PARAM_BOOL,
]);

// Con cualquiera de las dos conexiones
$allUsers = $db->select('users');
```

Los nombres de tabla y columna deben ser identificadores simples, con letras, números, guiones bajos o guiones. Los valores de los criterios se vinculan como parámetros.

#### Ordenamiento y límite

En ambas conexiones, el arreglo asociativo `options` admite:

| Opción | Valor predeterminado | Descripción |
| --- | --- | --- |
| `order_by` | `null` | Una columna por la cual ordenar. Con `null` no se agrega `ORDER BY`. |
| `direction` | `'ASC'` | `'ASC'` o `'DESC'`, sin distinción entre mayúsculas y minúsculas. `'DESC'` requiere `order_by`. |
| `limit` | `null` | Número máximo de filas; debe ser un entero no negativo. `0` devuelve una lista vacía y `null` no aplica límite. |

Por ejemplo, para obtener hasta diez usuarios activos, ordenados por identificador descendente:

```php
$users = $db->select(
    'users',
    ['id', 'name'],
    ['active' => true],
    options: ['order_by' => 'id', 'direction' => 'DESC', 'limit' => 10]
);
```

Se puede usar `limit` sin `order_by`, pero la base de datos no garantiza el orden de los resultados. Las claves desconocidas y los valores inválidos de `options` producen una `InvalidArgumentException`.

### Transacciones

Por lo regular, una transacción se ve más o menos así:

```php
// Ejemplo con PDO
$conn->beginTransaction();
try{
    // Aqui van las consultas
    $conn->commit();
} catch (\Throwable $e) {
    $conn->rollBack();
    throw $e;
}
```

La clase `Transaction` provee una manera de simplificar este proceso. Se puede utilizar para que el código sea más conciso y para asegurar que nunca se olvide revertir la transacción en caso de una excepción. El siguiente fragmento de código es funcionalmente equivalente al anterior:

```php
$db = rguezque\Database\Connection::autoConnect();

// Debe recibir un objeto de conexión, ya sea PDo o mysqli
$transaction = new \rguezque\Database\Transaction($db);
$result = $transaction->transactional(function(PDO $pdo) {
    // Aqui van las consultas
    // Si algo sale mal se debe lanzar una excepción
    throw new Exception('Algo salió mal');
});
```

Toda excepción lanzada dentro del _closure_ es relanzada después del _rollback_ por lo cual se debe manejar dentro de un bloque `try-catch`.

```php
$db = rguezque\Database\Connection::autoConnect();

$transaction = new \rguezque\Database\Transaction($db);
try {
    $result = $transaction->transactional(function(mysqli $db) {
    	$users = $db->query('SELECT name FROM users')->fetch_all(MYSQLI_ASSOC);
        if(!$users) {
            // Se aplica rollback automático
            throw new Exception('Sin usuarios registrados');
        }
        // Se aplica commit automático
        return $users;
	});
} catch(\Throwable $t) {
    // Hacer algo aquí con la excepción atrapada
}

```

> [!TIP]
>
> Al crear conexiones con `Connect::create` o `Connect::autoConnect` el objeto devuelto ya posee un método `ConnectionInterface::transactional` que se comporta de la misma forma que `Transaction::transactional`.

```php
$db = rguezque\Database\Connection::autoConnect();

$result = $db->transactional(function(\rguezque\Contract\ConnectionInterface $pdo) {
    // Aqui van las consultas
    // Si algo sale mal se debe lanzar una excepción
    throw new Exception('Algo salió mal');
});
```

## Middlewares

El método `Katya::middleware` permite registrar _middlewares_ a nivel de router, `Group::middleware` a nivel de grupos y `Route::middleware` a nivel de rutas.

Recibe un objeto que debe implementar `MiddlewareInterface` y su método `process(Request $request, callable $next): Response`. El argumento `$next` representa el siguiente middleware o, en última instancia, el controlador. Para continuar el flujo, llama a `$next($request)` y devuelve su respuesta; también puedes devolver un `Response` directamente para interrumpir la cadena.

Los middlewares de grupo se heredan y se ejecutan antes de los definidos en rutas individuales; ninguno sobrescribe a otro.

```php
require __DIR__.'/vendor/autoload.php';

use rguezque\{Katya, RedirectResponse, Request, Response, Session};
use rguezque\Contract\MiddlewareInterface;

$router = new Katya;

class CustomMiddleware implements MiddlewareInterface {
    public function process(Request $request, callable $next): Response {
        $session = Session::withNamespace('mi_sesion');
        if(!$session->has('logged')) {
            $session->destroy();
            // Devuelve una redirección
            return new RedirectResponse('/login');
        }

        return $next($request);
    }
}

$router->get('/user/{name}', function(Request $request) {
    $username = $request->getAttribute('name');
    return new Response(sprintf('The actual user is: %s', $username));
})->middleware(new CustomMiddleware);
```

> [!NOTE]
> - Los middlewares procesan la solicitud en el orden en que se registran dentro de cada nivel: primero los del router, luego los del grupo y finalmente los de la ruta.
> - Al regresar de `$next`, la respuesta recorre las capas en orden inverso.
> - Los middlewares a nivel de router se heredan a grupos y rutas; así como los middleware de grupo se heredan a sus rutas.

## Intercambio de recursos de origen cruzado (CORS)

_(Cross-Origin Resource Sharing)_. Esta configuración se define a través de un objeto `CorsConfig` en el cual se agregan los orígenes, y configuraciones adicionales. CORS es un ejemplo de middleware a nivel de router.

Los patrones regex de origen se proporcionan sin delimitadores PCRE; `CorsConfig` los ancla y añade sus propios delimitadores. Al usar credenciales, `allowed_headers => ['*']` refleja los encabezados solicitados durante el preflight, mientras que los encabezados expuestos deben enumerarse explícitamente.

```php
require __DIR__.'/vendor/autoload.php';

use rguezque\Katya;
use rguezque\CorsConfig;

$router = new Katya;
$cors_config = new CorsConfig();

$cors_config->addOrigin(
    'https://example.com', // La URL del origen
    ['GET', 'POST'], // Métodos permitidos para este origen
    [
        'allowed_headers' => ['Content-Type', 'Authorization'], // Encabezados permitidos recibir de este origen
        'expose_headers' => ['X-Total-Count', 'X-Token'], // Encabezados personalizados que deben ser mostrados en el frontend al devolver el response
        'max_age' => 7200, // 2 horas
        'supports_credentials' => true // Solo cuando se usa encabezados Authorization o Bearer
    ]
);

$cors_config->addOrigin(
    '(http(s)://)?(www\.)?localhost:4500', // También soporta regex
    ['GET', 'POST', 'DELETE'],
    [
        'allowed_headers' => ['Content-Type', 'X-Request-With'],
        'max_age' => 3600 // 1 hora
        'supports_credentials' => false,
    ]
);
```

Asigna la configuración de CORS al middleware predefinido `CorsHandler` que se encargará de gestionar el funcionamiento. Finalmente asignalo a nivel de router.

```php
$cors_handler = new CorsHandler($cors_config);
// Se asigna al router
$router = new Katya();
$router->middleware($cors_handler);
```

El manejo de CORS está habilitado por defecto. Puedes deshabilitarlo o habilitarlo en cualquier momento con `setEnabled(bool $enabled)`. Cuando está deshabilitado, `CorsHandler` pasa la solicitud al siguiente middleware sin procesar solicitudes preflight ni agregar encabezados CORS. Usa `isEnabled()` para consultar el estado actual:

```php
// Deshabilitar CORS
$cors_handler->setEnabled(false);
$cors_enabled = $cors_handler->isEnabled(); // false

// Volver a habilitar CORS
$cors_handler->setEnabled(true);
$cors_enabled = $cors_handler->isEnabled(); // true
```

Opcionalmente puedes inicializar `CorsConfig` con una configuración total o parcial para todos los orígenes. Si es parcial, será completada con valores default; si es total, reemplazará a la configuración default.

Las claves que no definas en cada configuración con `CorsConfig::addOrigin` serán completadas con la configuración default.

```php
// Configuración default de la clase CorsConfig
[
    'allowed_headers' => ['Content-Type'],
    'expose_headers'  => [],
    'max_age' => 86400, // 24 hours
    'supports_credentials' => false
];
```

> [!IMPORTANT]
> Por razones de seguridad, la especificación de CORS prohíbe el uso del comodín `*` en el encabezado `Access-Control-Allow-Origin` cuando `Access-Control-Allow-Credentials` está configurado en `true`. Los navegadores rechazarán la petición si intentas combinar ambos.
> Para que una solicitud con credenciales (como cookies o encabezados de autorización) funcione correctamente, debes especificar el dominio exacto del cliente en la respuesta del servidor.

```php
// Configuración incorrecta
// Access-Control-Allow-Origin: *
// Access-Control-Allow-Credentials: true
$cors_config->addOrigin(
    '*',
    ['GET', 'POST', 'DELETE'],
    ['supports_credentials' => true]
);

// Configuración correcta
// Access-Control-Allow-Origin: https://tuservicio.com
// Access-Control-Allow-Credentials: true
$cors_config->addOrigin(
    'https://tuservicio.com',
    ['GET', 'POST', 'DELETE'],
    ['supports_credentials' => true]
);
```

## Manejador de errores

Para registro de errores y ambiente de desarrollo se debe configurar `ErrorHandler` el cual recibe un objeto de configuración `ErrorhandlerConfig`

```php
date_default_timezone_set('America/Mexico_City');

$config = \rguezque\ErrorHandling\ErrorHandlerConfig::fromArray([
    'mode' => env('APP_ENV', 'development'),
    'debug' => env('APP_DEBUG', true),
    'log_path' => __DIR__.'/logs',
    'public_message' => 'Internal Server Error',
]);

(new \rguezque\ErrorHandling\ErrorHandler($config))->register();
```

Donde:

- `mode`: Define el ambiente de desarrollo, por default es `production` a menos que se especifique `development`. De esto depende si se muestra o no el _trace_ de los posibles errores.
- `debug`: Habilita el _trace_ de las excepciones.
- `log_path`: Especifica el directorio donde se creara el archivo de registro de errores `.log`.
- `public_message`: Mensaje público que se mostrará en `production`.

Ejecuta `ErrorHandler::register` para iniciar el servicio.

Para registrar errores en bloques `try-catch` usa `FileErrorLogger::log` el cual recibe dos argumentos: la excepción a registrar en el archivo `.log` y la configuración definida al inicio.

> [!TIP]
>
> - Puedes crear un _Facade_ para encapsular una instancia de `FileErrorLogger` y manejar de forma global el registro de errores en bloques `try-catch`.
> - Asegurate de definir tu zona horaria `set_default_timezone_set('America/Mexico_City')` antes de todo, de lo contrario los _logs_ mostrarán la fecha en `GMT` (Greenwich Mean Time) por default.

## Funciones auxiliares

Composer carga estas funciones automáticamente desde el namespace `rguezque\functions`. Para usarlas fuera de ese namespace, importa cada función con `use function`, por ejemplo:

```php
use function rguezque\functions\env;
use function rguezque\functions\str_path;

$environment = env('APP_ENV', 'production');
$path = str_path('users/'); // "/users"
```

Funciones definidas en `src/functions/helpers.php`:

- `env(string $key, mixed $default = null)`: Esta función devuelve el valor de una variable de entorno. si la variable no existe, devuelve el valor default especificado.

- `equals(string $str_one, string $str_two)`: Compara dos cadenas de texto y devuelve `true` si son iguales; `false` en caso contrario.

- `pipe(...$fns)`: Devuelve el resultado de ejecutar una secuencia de funciones en pipeline sobre un valor específico. Ej. `pipe('strtolower', 'ucwords', 'trim')('  jOHn dOE  ')` devuelve 'John Doe'.

- `set_secure_cookie(string $name, string $value, int $expiration_seconds = 86400, string $path = '/', string $domain = '', string $same_site = 'Lax')`: Crea una cookie con atributos `Secure`, `HttpOnly` y `SameSite`.

- `unset_secure_cookie(string $name, string $path = '/', string $domain = '', string $same_site = 'Lax')`: Elimina una cookie con los mismos atributos de seguridad; devuelve `false` si no existe en `$_COOKIE`.

- `getcookie(string $name, $default = null)`: Devuelve una cookie por nombre o el valor predeterminado si no existe.

- `add_trailing_slash(string $str)`: Agrega un _slash_ al final de una cadena de texto.

- `remove_trailing_slash(string $str)`: Elimina los _slashes_ al final de una cadena de texto.

- `add_leading_slash(string $str)`: Agrega un _slash_ al inicio de una cadena de texto.

- `remove_leading_slash(string $str)`: Elimina los _slashes_ al inicio de una cadena de texto.

- `namespace_format(string $namespace)`: Recorta las barras invertidas iniciales y finales del namespace y agrega una barra invertida al final.

- `str_path(string $path)`: Normaliza una ruta para que comience con `/` y no termine en `/`. Por ejemplo, `str_path('users/')` devuelve `'/users'`.

- `str_prepend(string $subject, string ...$prepend)`: Concatena las cadenas indicadas antes de `$subject`. Por ejemplo, `str_prepend('foo', 'bar', 'baz')` devuelve `'bazbarfoo'`.

- `str_append(string $subject, string ...$append)`: Concatena una o más cadenas al final de `$subject`, respetando el orden de los argumentos.

- `is_localhost()`: Devuelve `true` si la dirección IP del cliente es `127.0.0.1` o `::1`, o si el nombre del servidor es `localhost`.

- `to_bool`: Convierte un valor a su equivalente booleano. Por ejemplo, `1`, `"1"` o `"true"` devuelve `true`.

- `foreach_or_fallback(iterable $iterable, callable $each, callable $fallback)`: Permite iterar un array de datos y definir un fallback en caso de que el array esté vacío.

    ```php
    $names = ['john', 'maggie', 'jane', 'michael'];
    foreach_or_fallback(
        $names, 
        function($value, $key) {
            echo $value;
        }, 
        function() {
            echo 'No se encontraron datos';
        }
    )
    ```

También se cargan automáticamente las funciones de normalización de `src/functions/value_helpers.php`:

- `trimmed_string_or_null(mixed $value)`: Devuelve el valor escalar convertido a cadena y recortado, o `null` si no es escalar o queda vacío.
- `trimmed_string_or_default(mixed $value, string $default)`: Devuelve el valor escalar convertido a cadena y recortado, o el valor predeterminado si no es escalar o queda vacío.
- `string_or_default(mixed $value, string $default)`: Devuelve el valor escalar convertido a cadena sin recortar espacios, o el valor predeterminado si es `null`, `false` o no es escalar.
- `normalize_port(mixed $port, int $default = 3306, int $min = 0, int $max = 65535)`: Valida y normaliza un puerto entero; usa el valor predeterminado para entradas vacías y, si `$min` es `0`, también para `0`. Lanza `InvalidArgumentException` si el puerto no es un entero dentro del rango.
- `normalize_path(?string $path)`: Decodifica y elimina barras y espacios de los extremos de una ruta; devuelve `''` para valores nulos o vacíos.
- `normalize_host(mixed $host, string $default = '127.0.0.1')`: Decodifica y normaliza un host, quitando corchetes de direcciones IPv6; usa el valor predeterminado si queda vacío.
- `decode_component(mixed $value)`: Decodifica una cadena con `rawurldecode`; devuelve `''` si el valor no es una cadena.

## Pruebas

Instala las dependencias de desarrollo y ejecuta la suite de PHPUnit desde la raíz del proyecto:

```bash
composer install
composer test
```

Para ver el nombre de cada prueba ejecutada:

```bash
composer test -- --testdox
```
