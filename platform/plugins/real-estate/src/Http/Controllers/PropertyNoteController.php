<?php

namespace Botble\RealEstate\Http\Controllers;

use Botble\RealEstate\Enums\PropertyStatusEnum;
use Botble\RealEstate\Models\Property;
use Botble\RealEstate\Models\PropertyNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use SeoHelper;

/**
 * Private property notes for members and agents - one note per user per
 * property. The ajax endpoints are guard-agnostic (member first, then agent),
 * like the favourites toggle; the dashboard pages sit behind each guard's own
 * middleware.
 */
class PropertyNoteController extends Controller
{
    public function save(Request $request, $propertyId): JsonResponse
    {
        [$user, $userType] = PropertyNote::currentOwner();
        if (! $user) {
            return $this->unauthenticated($request);
        }

        $data = $request->validate([
            'notes' => 'required|string|max:5000',
        ], [], ['notes' => __('note')]);

        $property = Property::query()->select('id')->findOrFail($propertyId);

        $note = PropertyNote::query()->updateOrCreate(
            [
                'property_id' => $property->id,
                'user_id' => $user->getAuthIdentifier(),
                'user_type' => $userType,
            ],
            ['notes' => trim($data['notes'])]
        );

        return response()->json([
            'error' => false,
            'message' => __('Note saved'),
            'note' => $this->notePayload($note),
        ]);
    }

    public function destroy(Request $request, $propertyId): JsonResponse
    {
        [$user, $userType] = PropertyNote::currentOwner();
        if (! $user) {
            return $this->unauthenticated($request);
        }

        PropertyNote::query()
            ->forUser($user->getAuthIdentifier(), $userType)
            ->where('property_id', $propertyId)
            ->delete();

        return response()->json([
            'error' => false,
            'message' => __('Note deleted'),
        ]);
    }

    /**
     * Dashboard "Notes" page - rendered inside whichever dashboard (member or
     * agent) the route belongs to.
     */
    public function index(Request $request)
    {
        $userType = $request->routeIs('public.account.*') ? PropertyNote::TYPE_AGENT : PropertyNote::TYPE_MEMBER;
        $user = auth($userType === PropertyNote::TYPE_AGENT ? 'account' : 'member')->user();
        abort_unless($user, 403);

        SeoHelper::setTitle(__('Notes'));

        $notes = PropertyNote::query()
            ->forUser($user->getAuthIdentifier(), $userType)
            ->with(['property' => function ($query) {
                $query->select(['id', 'name', 'status', 'moderation_status', 'is_deleted'])->with('slugable');
            }])
            ->orderByDesc('updated_at')
            ->paginate(15);

        $view = $userType === PropertyNote::TYPE_AGENT
            ? 'plugins/real-estate::account.notes'
            : 'plugins/real-estate::member.notes';

        return view($view, compact('notes'));
    }

    /**
     * Whether the note's listing can still be opened publicly.
     */
    public static function isListingAvailable(?Property $property): bool
    {
        if (! $property || $property->is_deleted || ! $property->slugable) {
            return false;
        }

        $moderation = is_object($property->moderation_status) ? $property->moderation_status->getValue() : $property->moderation_status;
        $status = is_object($property->status) ? $property->status->getValue() : $property->status;

        return $moderation === 'approved' && $status !== PropertyStatusEnum::UNPUBLISHED;
    }

    protected function notePayload(PropertyNote $note): array
    {
        return [
            'property_id' => $note->property_id,
            'notes' => $note->notes,
            'updated_at' => \BaseHelper::formatDate($note->updated_at),
        ];
    }

    protected function unauthenticated(Request $request): JsonResponse
    {
        $back = $request->headers->get('referer');

        return response()->json([
            'error' => true,
            'message' => 'UserNotAuthenticated',
            'login_url' => route('member.login', $back ? ['redirect' => $back] : []),
        ], 401);
    }
}
