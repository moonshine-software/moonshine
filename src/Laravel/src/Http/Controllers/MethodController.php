<?php

declare(strict_types=1);

namespace MoonShine\Laravel\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Leeto\FastAttributes\Attributes;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Support\Attributes\AsyncMethod;
use MoonShine\Support\Enums\ToastType;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class MethodController extends MoonShineController
{
    private const array REPRESENTATION_HEADERS = [
        'content-type',
        'content-length',
        'content-encoding',
        'content-language',
        'content-location',
        'content-range',
    ];

    /**
     * @throws Throwable
     */
    public function __invoke(Request $request, CrudRequestContract $crudRequest, Container $container): Response
    {
        $toast = [
            'type' => 'info',
            'message' => $request->string('message')->value(),
        ];

        try {
            $method = $request->string('method')->value();
            $page = $crudRequest->getPage();
            $pageOrResource = $crudRequest->hasResource()
                ? ($crudRequest->getResource() ?? $page)
                : $page;

            $target = method_exists($page, $method) ? $page : $pageOrResource;

            if (! Attributes::for($target, AsyncMethod::class)->method($method)->first() instanceof AsyncMethod) {
                throw new RuntimeException("$method does not exist");
            }

            $callback = [$target, $method];

            if (! \is_callable($callback)) {
                throw new RuntimeException("$method is not callable");
            }

            $result = $container->call($callback);

            /** @var array{type: string, message: string} $toast */
            $toast = $request->session()->get('toast', $toast);
        } catch (Throwable $e) {
            report($e);

            $result = $e;
        }

        $request->session()->forget('toast');

        if ($result instanceof ValidationException) {
            return $this->json($result->getMessage(), data: [
                'message' => $result->getMessage(),
                'errors' => $result->errors(),
            ], messageType: ToastType::ERROR, status: $result->status);
        }

        if ($result instanceof JsonResponse) {
            return $result;
        }

        if ($result instanceof BinaryFileResponse || $result instanceof StreamedResponse) {
            return $result;
        }

        if (\is_string($result)) {
            return response($result);
        }

        // abort($response) and similar: the response was built on purpose, return it as Laravel's handler would
        if ($result instanceof HttpResponseException) {
            return $result->getResponse();
        }

        if ($result instanceof Throwable) {
            $status = $this->exceptionStatus($result);

            $response = $this->json(
                message: $result->getMessage() !== '' ? $result->getMessage() : (Response::$statusTexts[$status] ?? ''),
                messageType: ToastType::ERROR,
                status: $status,
            );

            if ($result instanceof HttpExceptionInterface) {
                // Status-specific headers (Retry-After, WWW-Authenticate…) stay; the JSON body owns its representation headers
                $response->headers->add(array_filter(
                    $result->getHeaders(),
                    static fn (string $name): bool => ! \in_array(strtolower($name), self::REPRESENTATION_HEADERS, true),
                    ARRAY_FILTER_USE_KEY,
                ));
            }

            return $response;
        }

        return $this->json(
            message: $toast['message'],
            redirect: $result instanceof RedirectResponse ? $result->getTargetUrl() : null,
            messageType: ToastType::from($toast['type']),
        );
    }

    /**
     * Keeps the status that Laravel would give these exceptions outside an async method.
     */
    private function exceptionStatus(Throwable $e): int
    {
        return match (true) {
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            $e instanceof AuthorizationException => $e->status() ?? Response::HTTP_FORBIDDEN,
            $e instanceof ModelNotFoundException => Response::HTTP_NOT_FOUND,
            default => Response::HTTP_INTERNAL_SERVER_ERROR,
        };
    }
}
