<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Services\NotificationInbox;
use App\Domain\Notifications\Notification;
use App\Http\Controllers\Concerns\PaginatesRestCollections;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\NotificationResource;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class NotificationController extends Controller
{
    use PaginatesRestCollections;

    public function __construct(private readonly NotificationInbox $inbox) {}

    public function index(Request $request): Response
    {
        $parameters = $this->pageParameters($request);
        $page = $this->inbox->page($request->user(), $parameters['after'] ?? null, $parameters['limit']);

        return $this->pageResponse($request, $page, ['limit' => $parameters['limit']],
            fn (Notification $notification) => (new NotificationResource($notification))->resolve($request));
    }

    public function unreadCount(Request $request): Response
    {
        $response = response()->json(['notificationUnreadCount' => $this->inbox->unreadCount($request->user())]);

        return $this->conditionalResponse($request, $response);
    }

    public function read(Request $request, ?string $notificationId = null): Response
    {
        abort_if($notificationId !== null && ! Str::isUuid($notificationId), 404);
        $this->validatedJson($request, [
            'notificationRead' => ['required', static function (string $attribute, mixed $value, Closure $fail): void {
                if ($value !== true) {
                    $fail('The notificationRead field must be true.');
                }
            }],
        ]);
        abort_unless($this->inbox->markRead($request->user(), $notificationId), 404);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
