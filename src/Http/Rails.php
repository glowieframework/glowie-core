<?php

namespace Glowie\Core\Http;

use Babel;
use Util;
use Exception;
use Glowie\Core\Exception\RoutingException;
use Glowie\Core\Exception\FileException;
use Glowie\Core\Collection;
use Glowie\Core\Element;
use Glowie\Core\Exception\HttpException;
use Glowie\Core\View\Buffer;

/**
 * Router and starting point for Glowie application.
 * @category Router
 * @package glowieframework/glowie-core
 * @author Glowie
 * @copyright Copyright (c) Glowie
 * @license MIT
 * @link https://glowie.gabrielsilva.dev.br
 * @see https://glowie.gabrielsilva.dev.br/docs/latest/basic-application-modules/routes
 */
class Rails
{

    /**
     * Auto routing setting.
     * @var bool
     */
    private static $autoRouting = false;

    /**
     * Current controller.
     * @var Controller
     */
    private static $controller;

    /**
     * Current middleware.
     * @var Middleware
     */
    private static $middleware;

    /**
     * Request instance.
     * @var Request
     */
    private static $request;

    /**
     * Response instance.
     * @var Response
     */
    private static $response;

    /**
     * Application routes.
     * @var array
     */
    private static $routes = [];

    /**
     * Current route name.
     * @var string
     */
    private static $currentRoute = '';

    /**
     * Current route params.
     * @var array
     */
    private static $currentParams = [];

    /**
     * Global middlewares.
     * @var array
     */
    private static $globalMiddlewares = [];

    /**
     * Grouped routes group name.
     * @var string|null
     */
    private static $group = null;

    /**
     * Grouped routes prefix.
     * @var string
     */
    private static $prefix = '';

    /**
     * Grouped routes domain prefix.
     * @var string|null
     */
    private static $domain = null;

    /**
     * Grouped routes middlewares.
     * @var array
     */
    private static $middlewares = [];

    /**
     * Default controller name.
     * @var string
     */
    private static $defaultController = 'Glowie\Controllers\Main';

    /**
     * Class aliases.
     * @var array
     */
    private static $aliases = [];

    /**
     * Loads the route configuration file.
     */
    public static function load()
    {
        $file = Util::location('config/Routes.php');
        if (!is_file($file)) {
            $e = new FileException('Route configuration file "' . $file . '" was not found');
            $e->setSuggestion('Check if the file exists and it is readable in your filesystem.');
            throw $e;
        }
        require_once($file);
    }

    /**
     * Sets a named alias to a controller or middleware.
     * @param string|array $alias Alias name or an associative array of aliases, where the key is the name of the alias and the value is the target class.
     * @param string|null $target (Optional) The target namespaced class name of this alias. You can use `ClassName::class` to get this property correctly.
     * @return Rails Returns the current instance for nested calls.
     */
    public static function alias($alias, ?string $target = null)
    {
        if (Util::isAssociativeArray($alias)) {
            self::$aliases = array_merge(self::$aliases, $alias);
            return new static;
        }

        if (is_empty($target)) throw new Exception('Alias target cannot be empty');
        self::$aliases[$alias] = $target;
        return new static;
    }

    /**
     * Setup a new route for the application.
     * @param string $route The route URI to setup.
     * @param string|null $controller (Optional) The namespaced controller name or alias that this route will instantiate.\
     * You can use `ControllerName::class` to get this property correctly. Empty will use the default controller.
     * @param string|null $action (Optional) The action name from the controller that this route will instantiate. Empty will use a **camelCase** version of the route.
     * @param string|string[] $methods (Optional) HTTP methods that this route accepts. Can be a single method or an array of methods. Leave empty for all.
     * @param string|null $name (Optional) Route name. Empty will be generated automatically.
     * @return Rails Returns the current instance for nested calls.
     */
    public static function addRoute(string $route, ?string $controller = null, ?string $action = null, $methods = [], ?string $name = null)
    {
        // Generates an unique route name
        if (is_empty($name)) {
            $name = Util::slug($route, '-', true);
            if (!empty(self::$routes[$name])) $name .=  '.' . uniqid();
        }

        // Checks for duplicate route names
        if (!empty(self::$routes[$name])) throw new RoutingException('Duplicate route name: "' . $name . '"');

        // Gets the action and controller
        if (is_empty($action)) $action = Util::camelCase($route);
        if (is_empty($controller)) $controller = self::$defaultController;

        // Adds the route
        self::$routes[$name] = [
            'name' => $name,
            'uri' => trim(self::$prefix . $route, '/'),
            'controller' => $controller,
            'action' => $action,
            'methods' => (array)$methods,
            'group' => self::$group,
            'middleware' => self::$middlewares,
            'domain' => self::$domain
        ];

        return new static;
    }

    /**
     * Setup an anonymous (controller-independent) route for the application.
     * @param string $route The route URI to setup.
     * @param callable $callback A function to run anonymously. A generic controller instance will be passed as the first param of this function.
     * @param string|string[] $methods (Optional) HTTP methods that this route accepts. Can be a single method or an array of methods. Leave empty for all.
     * @param string|null $name (Optional) Route name. Empty will be generated automatically.
     * @return Rails Returns the current instance for nested calls.
     */
    public static function addAnonymous(string $route, callable $callback, $methods = [], ?string $name = null)
    {
        // Generates an unique route name
        if (is_empty($name)) {
            $name = Util::slug($route, '-', true);
            if (!empty(self::$routes[$name])) $name .=  '.' . uniqid();
        }

        // Checks for duplicate route names
        if (!empty(self::$routes[$name])) throw new RoutingException('Duplicate route name: "' . $name . '"');

        // Adds the route
        self::$routes[$name] = [
            'name' => $name,
            'uri' => trim(self::$prefix . $route, '/'),
            'controller' => Generic::class,
            'action' => 'action',
            'callback' => $callback,
            'methods' => (array)$methods,
            'group' => self::$group,
            'middleware' => self::$middlewares,
            'domain' => self::$domain
        ];

        return new static;
    }

    /**
     * Setup a route that renders a view file.
     * @param string $route The route URI to setup.
     * @param string $view View filename. Must be a **.phtml** file inside **app/views** folder, extension is not needed.
     * @param array $params (Optional) Parameters to pass into the view. Should be an associative array with each variable name and value.
     * @param string|string[] $methods (Optional) HTTP methods that this route accepts. Can be a single method or an array of methods. Leave empty for all.
     * @param string|null $name (Optional) Route name. Empty will be generated automatically.
     * @return Rails Returns the current instance for nested calls.
     */
    public static function addView(string $route, string $view, array $params = [], $methods = [], ?string $name = null)
    {
        $callback = function (Generic $controller) use ($view, $params) {
            return $controller->renderView($view, $params);
        };

        return self::addAnonymous($route, $callback, $methods, $name);
    }

    /**
     * Setup a route that renders a layout file.
     * @param string $route The route URI to setup.
     * @param string $layout Layout filename. Must be a **.phtml** file inside **app/views/layouts** folder, extension is not needed.
     * @param string|null $view (Optional) View filename to render within layout. You can place its content by using `$this->getView()`\
     * inside the layout file. Must be a **.phtml** file inside **app/views** folder, extension is not needed.
     * @param array $params (Optional) Parameters to pass into the rendered view and layout. Should be an associative array with each variable name and value.
     * @param string|string[] $methods (Optional) HTTP methods that this route accepts. Can be a single method or an array of methods. Leave empty for all.
     * @param string|null $name (Optional) Route name. Empty will be generated automatically.
     * @return Rails Returns the current instance for nested calls.
     */
    public static function addLayout(string $route, string $layout, ?string $view = null, array $params = [], $methods = [], ?string $name = null)
    {
        $callback = function (Generic $controller) use ($layout, $view, $params) {
            return $controller->renderLayout($layout, $view, $params);
        };

        return self::addAnonymous($route, $callback, $methods, $name);
    }

    /**
     * Setup a new protected route for the application.
     * @param string $route The route URI to setup.
     * @param string|array $middleware (Optional) The namespaced middleware name or alias that this route will use to protect itself.\
     * You can use `MiddlewareName::class` to get this property correctly. You can also use an array of multiple middlewares.
     * @param string|null $controller (Optional) The namespaced controller name or alias that this route will instantiate.\
     * You can use `ControllerName::class` to get this property correctly. Empty will use the default controller.
     * @param string|null $action (Optional) The action name from the controller that this route will instantiate.
     * @param string|string[] $methods (Optional) HTTP methods that this route accepts. Can be a single method or an array of methods. Leave empty for all.
     * @param string|null $name (Optional) Route name. Empty will be generated automatically.
     * @return Rails Returns the current instance for nested calls.
     */
    public static function addProtectedRoute(string $route, $middleware = 'Glowie\Middlewares\Authenticate', ?string $controller = null, ?string $action = null, $methods = [], ?string $name = null)
    {
        // Generates an unique route name
        if (is_empty($name)) {
            $name = Util::slug($route, '-', true);
            if (!empty(self::$routes[$name])) $name .=  '.' . uniqid();
        }

        // Checks for duplicate route names
        if (!empty(self::$routes[$name])) throw new RoutingException('Duplicate route name: "' . $name . '"');

        // Gets the action, controller and middleware
        if (is_empty($action)) $action = Util::camelCase($route);
        if (is_empty($controller)) $controller = self::$defaultController;
        if (is_empty($middleware)) throw new RoutingException('Middleware cannot be empty for route "' . $name . '"');

        // Adds the route
        self::$routes[$name] = [
            'name' => $name,
            'uri' => trim(self::$prefix . $route, '/'),
            'controller' => $controller,
            'action' => $action,
            'middleware' => array_merge(self::$middlewares, (array)$middleware),
            'methods' => (array)$methods,
            'group' => self::$group,
            'domain' => self::$domain
        ];

        return new static;
    }

    /**
     * Setup an anonymous (controller-independent) protected route for the application.
     * @param string $route The route URI to setup.
     * @param callable $callback A function to run anonymously. A generic controller instance will be passed as the first param of this function.
     * @param string|array $middleware (Optional) The namespaced middleware name or alias that this route will use to protect itself.\
     * You can use `MiddlewareName::class` to get this property correctly. You can also use an array of multiple middlewares.
     * @param string|string[] $methods (Optional) HTTP methods that this route accepts. Can be a single method or an array of methods. Leave empty for all.
     * @param string|null $name (Optional) Route name. Empty will be generated automatically.
     * @return Rails Returns the current instance for nested calls.
     */
    public static function addProtectedAnonymous(string $route, callable $callback, $middleware = 'Glowie\Middlewares\Authenticate', $methods = [], ?string $name = null)
    {
        // Generates an unique route name
        if (is_empty($name)) {
            $name = Util::slug($route, '-', true);
            if (!empty(self::$routes[$name])) $name .=  '.' . uniqid();
        }

        // Checks for duplicate route names and empty middleware
        if (!empty(self::$routes[$name])) throw new RoutingException('Duplicate route name: "' . $name . '"');
        if (is_empty($middleware)) throw new RoutingException('Middleware cannot be empty for route "' . $name . '"');

        // Adds the route
        self::$routes[$name] = [
            'name' => $name,
            'uri' => trim(self::$prefix . $route, '/'),
            'controller' => Generic::class,
            'action' => 'action',
            'middleware' => array_merge(self::$middlewares, (array)$middleware),
            'callback' => $callback,
            'methods' => (array)$methods,
            'group' => self::$group,
            'domain' => self::$domain
        ];

        return new static;
    }

    /**
     * Setup a new redirect route for the application.
     * @param string $route The route URI to redirect.
     * @param string $target The target URL to redirect this route to.
     * @param int|null $code (Optional) HTTP status code to pass with the redirect.
     * @param string|string[] $methods (Optional) HTTP methods that this route accepts. Can be a single method or an array of methods. Leave empty for all.
     * @param string|null $name (Optional) Route name. Empty will be generated automatically.
     * @return Rails Returns the current instance for nested calls.
     */
    public static function addRedirect(string $route, string $target, ?int $code = null, $methods = [], ?string $name = null)
    {
        // Generates an unique route name
        if (is_empty($name)) {
            $name = Util::slug($route, '-', true);
            if (!empty(self::$routes[$name])) $name .=  '.' . uniqid();
        }

        // Checks for duplicate route names and target
        if (!empty(self::$routes[$name])) throw new RoutingException('Duplicate route name: "' . $name . '"');
        if (is_empty($target)) throw new RoutingException('Redirect target cannot be empty for route "' . $name . '"');

        // Adds the route
        self::$routes[$name] = [
            'name' => $name,
            'uri' => trim(self::$prefix . $route, '/'),
            'redirect' => $target,
            'code' => $code ?? config('other.default_redirect_code', Response::HTTP_FOUND),
            'methods' => (array)$methods,
            'group' => self::$group,
            'middleware' => self::$middlewares,
            'domain' => self::$domain
        ];

        return new static;
    }

    /**
     * Sets the name for the last added route.
     * @param string $name Name to set for the route.
     * @return Rails Returns the current instance for nested calls.
     */
    public function name(string $name)
    {
        if (empty(self::$routes)) throw new RoutingException('No route was added to be modified');
        $i = array_key_last(self::$routes);
        self::$routes[$name] = self::$routes[$i];
        self::$routes[$name]['name'] = $name;
        if ($i !== $name) unset(self::$routes[$i]);
        return $this;
    }

    /**
     * Sets the accepted HTTP methods for the last added route.
     * @param string|string[] $methods Single method or an array of methods. Leave empty for all.
     * @return Rails Returns the current instance for nested calls.
     */
    public function methods($methods)
    {
        if (empty(self::$routes)) throw new RoutingException('No route was added to be modified');
        $i = array_key_last(self::$routes);
        self::$routes[$i]['methods'] = (array)$methods;
        return $this;
    }

    /**
     * Sets the middleware for the last added route.
     * @param string|array $middleware The namespaced middleware name or alias that this route will use to protect itself.\
     * You can use `MiddlewareName::class` to get this property correctly. You can also use an array of multiple middlewares.
     * @return Rails Returns the current instance for nested calls.
     */
    public function middleware($middleware)
    {
        if (empty(self::$routes)) throw new RoutingException('No route was added to be modified');
        $i = array_key_last(self::$routes);
        self::$routes[$i]['middleware'] = array_merge(self::$routes[$i]['middleware'], (array)$middleware);
        return $this;
    }

    /**
     * Sets the domain name for the last added route.
     * @param string $domain Domain name. Do not include http:// or https://.
     * @return Rails Returns the current instance for nested calls.
     */
    public function setDomain(string $domain)
    {
        if (empty(self::$routes)) throw new RoutingException('No route was added to be modified');
        $i = array_key_last(self::$routes);
        self::$routes[$i]['domain'] = $domain;
        return $this;
    }

    /** Sets the group name for the last added route.
     * @param string $group Group name.
     * @return Rails Returns the current instance for nested calls.
     */
    public function setGroup(string $group)
    {
        if (empty(self::$routes)) throw new RoutingException('No route was added to be modified');
        $i = array_key_last(self::$routes);
        self::$routes[$i]['group'] = $group;
        return $this;
    }

    /**
     * Adds a new resource route.
     * @param string $name Name of the resource. It will be used to generate the URIs.
     * @param string $controller (Optional) The namespaced controller name or alias that this resource will instantiate.\
     * You can use `ControllerName::class` to get this property correctly. Empty will use the default controller.
     * @param string[] $except (Optional) Array of ignored actions in the resource.
     */
    public static function addResource(string $name, string $controller = '', array $except = [])
    {
        if (!in_array('create', $except)) self::addRoute($name . '/create', $controller, 'create', 'GET', $name . '-create');
        if (!in_array('index', $except)) self::addRoute($name, $controller, 'index', 'GET', $name . '-index');
        if (!in_array('store', $except)) self::addRoute($name, $controller, 'store', 'POST', $name . '-store');
        if (!in_array('edit', $except)) self::addRoute($name . '/:id/edit', $controller, 'edit', 'GET', $name . '-edit');
        if (!in_array('show', $except)) self::addRoute($name . '/:id', $controller, 'show', 'GET', $name . '-show');
        if (!in_array('update', $except)) self::addRoute($name . '/:id', $controller, 'update', ['PUT', 'PATCH'], $name . '-update');
        if (!in_array('destroy', $except)) self::addRoute($name . '/:id', $controller, 'destroy', 'DELETE', $name . '-destroy');
    }

    /**
     * Maps multiple routes at once.
     * @param array $routes Associative array of routes to map. The key must be the route URI and the value must be an array\
     * with the **controller, action and name** (in this order). Parameters are optional.
     * @param string|string[] $methods (Optional) HTTP methods that these routes accept. Can be a single method or an array of methods. Leave empty for all.
     */
    public static function mapRoutes(array $routes, $methods = [])
    {
        foreach ($routes as $route => $config) {
            $config = (array)$config;
            self::addRoute($route, $config[0] ?? '', $config[1] ?? null, $methods, $config[2] ?? '');
        }
    }

    /**
     * Maps multiple protected routes at once.
     * @param array $routes Associative array of routes to map. The key must be the route URI and the value must be an array\
     * with the **controller, action and name** (in this order). Parameters are optional.
     * @param string|array $middleware (Optional) The namespaced middleware name or alias that these routes will use to protect themself.\
     * You can use `MiddlewareName::class` to get this property correctly. You can also use an array of multiple middlewares.
     * @param string|string[] $methods (Optional) HTTP methods that these routes accept. Can be a single method or an array of methods. Leave empty for all.
     */
    public static function mapProtectedRoutes(array $routes, $middleware = 'Glowie\Middlewares\Authenticate', $methods = [])
    {
        foreach ($routes as $route => $config) {
            $config = (array)$config;
            self::addProtectedRoute($route, $middleware, $config[0] ?? '', $config[1] ?? null, $methods, $config[2] ?? '');
        }
    }

    /**
     * Groups a collection of routes inside a named group.
     * @param string $name Group name.
     * @param callable $callback A function with the grouped route definition methods.
     * @param bool $prefix (Optional) Prepend the group name as a path prefix in all grouped routes.
     */
    public static function groupRoutes(string $name, callable $callback, bool $prefix = false)
    {
        if (is_empty($name)) throw new RoutingException('Route group name cannot be empty');
        self::$group = $name;
        if ($prefix) self::$prefix = rtrim($name, '/') . '/';
        call_user_func($callback);
        self::$group = null;
        self::$prefix = '';
    }

    /**
     * Groups a collection of routes to a specific domain name.
     * @param string $domain Domain name. Do not include http:// or https://.
     * @param callable $callback A function with the grouped route definition methods.
     */
    public static function domain(string $domain, callable $callback)
    {
        if (is_empty($domain)) throw new RoutingException('Route domain name cannot be empty');
        self::$domain = $domain;
        call_user_func($callback);
        self::$domain = null;
    }

    /**
     * Groups a collection of routes into a single or a group of middlewares.
     * @param string|array $middleware (Optional) The namespaced middleware name or alias that these routes will use to protect themself.\
     * You can use `MiddlewareName::class` to get this property correctly. You can also use an array of multiple middlewares.
     * @param callable $callback A function with the grouped route definition methods.
     */
    public static function protected($middleware, callable $callback)
    {
        self::$middlewares = (array)$middleware;
        call_user_func($callback);
        self::$middlewares = [];
    }

    /**
     * Groups a collection of routes into a single controller.
     * @param string $controller The namespaced controller name or alias that this routes will instantiate.\
     * You can use `ControllerName::class` to get this property correctly.
     * @param callable $callback A function with the grouped route definition methods.
     */
    public static function controller(string $controller, callable $callback)
    {
        if (is_empty($controller)) throw new RoutingException('Controller name cannot be empty');
        self::$defaultController = $controller;
        call_user_func($callback);
        self::$defaultController = 'Glowie\Controllers\Main';
    }

    /**
     * Sets a middleware to all application routes.
     * @param string|array $middleware The namespaced middleware name or alias that all routes will use to protect themself.\
     * You can use `MiddlewareName::class` to get this property correctly. You can also use an array of multiple middlewares.
     */
    public static function setGlobalMiddleware($middleware)
    {
        self::$globalMiddlewares = array_merge(self::$globalMiddlewares, (array)$middleware);
    }

    /**
     * Sets the auto routing feature on or off.
     * @param bool $option (Optional) **True** for turning on auto routing or **false** for turning it off.
     */
    public static function setAutoRouting(bool $option = true)
    {
        self::$autoRouting = $option;
    }

    /**
     * Gets an specific route configuration.
     * @param string $route Name of the route to get.
     * @return array|null Returns the route setting as an array if valid or null if not.
     */
    public static function getRoute(string $route)
    {
        return self::$routes[$route] ?? null;
    }

    /**
     * Gets all routes configuration as a Collection.
     * @return Collection Returns all routes.
     */
    public static function getAllRoutes()
    {
        return collect(self::$routes);
    }

    /**
     * Gets the current route name.
     * @return string Returns the current route name.
     */
    public static function getCurrentRoute()
    {
        return self::$currentRoute;
    }

    /**
     * Gets the current route group name.
     * @return string|null Returns the current route group name or `null` if the route is not in any group.
     */
    public static function getCurrentGroup()
    {
        return self::$routes[self::$currentRoute]['group'] ?? null;
    }

    /**
     * Gets the current route params.
     * @return Element An Element with the current route params.
     */
    public static function getParams()
    {
        return element(self::$currentParams);
    }

    /**
     * Returns the current Request instance.
     * @return Request Request instance.
     */
    public static function getRequest()
    {
        return self::$request;
    }

    /**
     * Returns the current Response instance.
     * @return Response Response instance.
     */
    public static function getResponse()
    {
        return self::$response;
    }

    /**
     * Returns the current Controller instance.
     * @return Controller Controller instance.
     */
    public static function getController()
    {
        return self::$controller;
    }

    /**
     * Returns the current Middleware instance.
     * @return Middleware Middleware instance.
     */
    public static function getMiddleware()
    {
        return self::$middleware;
    }

    /**
     * Initializes application routing.
     */
    public static function init()
    {
        // Creates the request and response instance
        self::$request = new Request();
        self::$response = new Response();

        // Sets the response CORS headers
        self::$response->applyCors();

        // Sets the URL tracking
        self::$request->trackRequestUrls();

        // Retrieves the request URI
        $route = self::$request->getURI();

        // Checks for maintenance mode
        if (config('maintenance.enabled', false)) {
            // Validates secret bypass route
            $cookies = Cookies::make();
            $key = config('maintenance.bypass_key');
            if (is_empty($key)) throw new Exception('Application maintenance bypass key was not defined');

            // Saves the maintenance key in the cookies
            if ($route === $key) {
                $cookies->set('glowie_maintenance_key', $key);
                return self::$response->redirectBase();
            }

            // Validates the cookie
            if ($cookies->get('glowie_maintenance_key') != $key) {
                return self::callErrorMethod(Response::HTTP_SERVICE_UNAVAILABLE, 'Service Unavailable');
            }
        }

        // Matches a valid route pattern
        $config = self::matchRoute($route);
        self::$currentRoute = $route;

        // Checks for method not allowed
        if ($config === false) return self::callErrorMethod(Response::HTTP_METHOD_NOT_ALLOWED, 'Method Not Allowed');

        // Checks if route was found
        if (!is_null($config)) {
            // Parse parameters and route name
            self::$currentParams = $config['params'];
            self::$currentRoute = $config['name'];
            self::$request->mergeRouteParams(self::$currentParams);
            $mergedParams = array_merge([self::$request], array_values(self::$currentParams));

            // Checks if there is a redirect configuration
            if (!empty($config['redirect'])) {
                return self::$response->redirect($config['redirect'], $config['code']);
            }

            // Gets the controller
            $controller = isset($config['callback']) ? Generic::class : $config['controller'];

            // If the controller class does not exist, try to use an alias or throw an error
            if (!class_exists($controller)) {
                $alias = explode(':', $controller, 2);
                if (!empty(self::$aliases[$alias[0]])) {
                    $controller = self::$aliases[$alias[0]];
                } else {
                    $e = new RoutingException("Controller \"{$controller}\" was not found");
                    $e->setSuggestion('Check if the controller class exists and it is in the correct namespace under Glowie\Controllers.');
                    throw $e;
                }
            }

            // Instantiates the controller
            self::$controller = new $controller($alias[1] ?? null);

            // Checks for the route middlewares
            $config['middleware'] = array_merge(self::$globalMiddlewares, $config['middleware'] ?? []);

            if (!empty($config['middleware'])) {
                // Runs each middleware
                foreach ($config['middleware'] as $middleware) {
                    // If middleware class does not exist, try to use an alias or throw an error
                    if (!class_exists($middleware)) {
                        $alias = explode(':', $middleware, 2);
                        if (!empty(self::$aliases[$alias[0]])) {
                            $middleware = self::$aliases[$alias[0]];
                        } else {
                            throw new RoutingException("\"{$middleware}\" was not found");
                        }
                    }

                    // Instantiates the middleware
                    try {
                        self::$middleware = new $middleware($alias[1] ?? null);
                        if (self::$middleware->checkShouldIgnore()) continue;

                        // Calls middleware init() method
                        if (is_callable([self::$middleware, 'init'])) call_user_func_array([self::$middleware, 'init'], $mergedParams);

                        // Calls middleware handle() method
                        $response = call_user_func_array([self::$middleware, 'handle'], $mergedParams);

                        // Checks for middleware response
                        if ($response) {
                            if (is_callable([self::$middleware, 'success'])) call_user_func_array([self::$middleware, 'success'], $mergedParams);
                        } else {
                            // Calls middleware fail() method or returns the default error response
                            if (is_callable([self::$middleware, 'fail'])) {
                                return call_user_func_array([self::$middleware, 'fail'], $mergedParams);
                            } else {
                                return self::callErrorMethod(Response::HTTP_FORBIDDEN, 'Forbidden');
                            }
                        }
                    } catch (HttpException $e) {
                        // Handles HTTP exceptions thrown in the middleware
                        return self::callErrorMethod($e->getCode(), $e->getMessage());
                    }
                }
            }

            // Checks for anonymous controller
            if (isset($config['callback'])) {
                try {
                    return self::$controller->action($config['callback'], $mergedParams);
                } catch (HttpException $e) {
                    return self::callErrorMethod($e->getCode(), $e->getMessage());
                }
            }

            // Gets the action
            $action = $config['action'];

            // If action does not exist, throw an error
            if (is_callable([self::$controller, $action])) {
                try {
                    // Runs the controller init() method
                    if (is_callable([self::$controller, 'init'])) call_user_func_array([self::$controller, 'init'], $mergedParams);

                    // Calls action
                    return call_user_func_array([self::$controller, $action], $mergedParams);
                } catch (HttpException $e) {
                    return self::callErrorMethod($e->getCode(), $e->getMessage());
                }
            } else {
                $e = new RoutingException("Action \"{$action}()\" not found in \"{$controller}\"");
                $e->setSuggestion("Check if the controller implements a public function named \"{$action}()\".");
                throw $e;
            }
        } else if (self::$autoRouting) {
            // Get URI parameters
            $autoroute = explode('/', trim($route, '/'));

            // If no route was specified
            if ($route === '/') {
                $controller = 'Glowie\Controllers\Main';
                $action = 'index';
                return self::callAutoRoute($controller, $action);

                // If only the controller was specified
            } else if (count($autoroute) === 1) {
                $controller = 'Glowie\Controllers\\' . Util::pascalCase($autoroute[0]);
                $action = 'index';
                return self::callAutoRoute($controller, $action);

                // Controller and action were specified
            } else if (count($autoroute) === 2) {
                $controller = 'Glowie\Controllers\\' . Util::pascalCase($autoroute[0]);
                $action = Util::camelCase($autoroute[1]);
                return self::callAutoRoute($controller, $action);

                // Controller, action and parameters were specified
            } else {
                $controller = 'Glowie\Controllers\\' . Util::pascalCase($autoroute[0]);
                $action = Util::camelCase($autoroute[1]);
                $params = array_slice($autoroute, 2);
                return self::callAutoRoute($controller, $action, $params);
            }
        } else {
            // Route was not found
            return self::callErrorMethod(Response::HTTP_NOT_FOUND, 'Not Found');
        }
    }

    /**
     * Matches an URI against the application routes.
     * @param string $uri URI to match.
     * @return array|null Returns the route configuration as an associative array if a route was matched, null otherwise.
     */
    private static function matchRoute(string $uri)
    {
        // Prepare result
        $config = null;
        $invalidMethod = null;

        // Loops through each route to match a valid pattern
        foreach (self::$routes as $item) {
            // Creates a regex replacing dynamic parameters to valid regex patterns
            $regex = '~^' . preg_replace('(\\\:\w+)', '([^\/]+)', preg_quote($item['uri'], '/')) . '$~';
            if (preg_match_all($regex, trim($uri, '/'), $params)) {
                // Check route domain
                if (!is_null($item['domain']) && self::$request->getHostname() !== $item['domain']) continue;

                // Checks if there is a request method configuration
                if (!empty($item['methods'])) {
                    $item['methods'] = array_map('strtoupper', $item['methods']);
                    if (!in_array(self::$request->getMethod(), $item['methods'])) {
                        $invalidMethod = $item;
                        continue;
                    }
                }

                // Parse route parameters
                $result = [];
                if (!empty($params)) {
                    if (preg_match_all('~:(\w+)~', $item['uri'], $segments) && !empty($segments[1])) {
                        array_shift($params);
                        $result = array_combine($segments[1], array_column($params, 0));
                    }
                }

                // Saves the configuration
                $config = $item;
                $config['params'] = $result;
                break;
            }
        }

        // Checks for invalid method matched
        if (is_null($config) && $invalidMethod) return false;

        // Return result
        return $config;
    }

    /**
     * Calls an error action in Error controller or a fallback view.
     * @param int $statusCode HTTP status code to send in the response.
     * @param string $title Default error view title.
     * @return void
     */
    private static function callErrorMethod(int $statusCode, string $title)
    {
        // Checks if error controller exists
        $controller = 'Glowie\Controllers\Error';
        $controllerAlt = 'Glowie\Controllers\ErrorController';

        if (class_exists($controller)) {
            self::$controller = new $controller;
        } else if (class_exists($controllerAlt)) {
            self::$controller = new $controllerAlt;
        }

        // Checks if method is implemented
        $method = Util::pascalCase($title);
        self::$response->setStatusCode($statusCode);
        if (!is_callable([self::$controller, $method])) {
            $text = Babel::get('errors.' . Util::snakeCase($title), [], null, $title);
            return self::loadDefaultErrorView([
                'title' => "$statusCode | $text",
                'code' => $statusCode,
                'message' => $text
            ]);
        }

        // Dispatches the init and error methods
        $mergedParams = array_merge([self::$request], array_values(self::$currentParams));
        if (is_callable([self::$controller, 'init'])) call_user_func_array([self::$controller, 'init'], $mergedParams);
        call_user_func_array([self::$controller, $method], $mergedParams);
    }

    /**
     * Calls the auto routing settings.
     * @param string $controller Controller name.
     * @param string $action Action name.
     * @param array $params (Optional) Route parameters.
     */
    private static function callAutoRoute(string $controller, string $action, array $params = [])
    {
        // Checks if the controller class exists
        $controllerAlt = $controller . 'Controller';

        if (class_exists($controller)) {
            self::$controller = new $controller;
        } else if (class_exists($controllerAlt)) {
            self::$controller = new $controllerAlt;
        } else {
            return self::callErrorMethod(Response::HTTP_NOT_FOUND, 'Not Found');
        }

        // Parses the route params
        if (!empty($params)) {
            $keys = array_map(function ($key) {
                return 'param' . ($key + 1);
            }, array_keys($params));
            $params = array_combine($keys, $params);
        }

        self::$currentParams = $params;
        self::$request->mergeRouteParams($params);

        // Checks if the action exists
        if (is_callable([self::$controller, $action])) {
            try {
                $mergedParams = array_merge([self::$request], array_values(self::$currentParams));
                if (is_callable([self::$controller, 'init'])) call_user_func_array([self::$controller, 'init'], $mergedParams);
                call_user_func_array([self::$controller, $action], $mergedParams);
            } catch (HttpException $e) {
                return self::callErrorMethod($e->getCode(), $e->getMessage());
            }
        } else {
            self::callErrorMethod(Response::HTTP_NOT_FOUND, 'Not Found');
        };
    }

    /**
     * Loads the default error view.
     * @param array $params Array of parameters to parse into the view.
     */
    private static function loadDefaultErrorView(array $params)
    {
        // Clear output buffer
        if (Buffer::isActive()) Buffer::clean();

        // Checks if the request wants a JSON response
        if (self::$request->acceptsJson()) {
            self::$response->setStatusCode($params['code'])->setJson([
                'status' => false,
                'error' => [
                    'code' => $params['code'],
                    'message' => $params['message']
                ]
            ]);
            return;
        }

        // Returns the default error view
        extract($params);
        include(__DIR__ . '/../Error/Views/default.phtml');
    }
}
