<?php
declare(strict_types=1);

namespace TestApp\MapSupport;

use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\BaseApplication;
use Cake\Http\MiddlewareQueue;

/**
 * Minimal application with a non-empty global middleware queue, used to
 * exercise RouteMap application middleware reporting without touching TestApp.
 */
class Application extends BaseApplication
{
    /**
     * Add middleware for the application.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue.
     * @return \Cake\Http\MiddlewareQueue
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue->add(new ErrorHandlerMiddleware([]));

        return $middlewareQueue;
    }
}
