<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BehaviorEventType;
use App\Http\Controllers\Controller;
use App\Jobs\PublishKafkaEvent;
use App\Kafka\KafkaEvent;
use App\Models\UserBehavior;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum;

class BehaviorController extends Controller
{
    /**
     * Record a behavior event.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_type' => ['required', 'string', new Enum(BehaviorEventType::class)],
            'product_id' => 'required_unless:event_type,search|nullable|integer',
            'metadata' => 'nullable|array',
        ]);

        $eventType = BehaviorEventType::from($validated['event_type']);

        $behavior = UserBehavior::record(
            customerId: $request->user()->id,
            eventType: $eventType,
            productId: $validated['product_id'] ?? null,
            metadata: $validated['metadata'] ?? null,
            channelId: core()->getCurrentChannel()?->id,
        );

        $this->dispatchKafkaEvent($eventType, $request, $validated);

        return response()->json(['data' => $behavior], 201);
    }

    /**
     * List behavior history for the authenticated customer.
     */
    public function index(Request $request): JsonResponse
    {
        $behaviors = UserBehavior::where('customer_id', $request->user()->id)
            ->latest()
            ->paginate($request->integer('per_page', 50));

        return response()->json($behaviors);
    }

    /**
     * Dispatch corresponding Kafka event if one exists.
     */
    private function dispatchKafkaEvent(BehaviorEventType $eventType, Request $request, array $validated): void
    {
        $kafkaEvent = match ($eventType) {
            BehaviorEventType::ProductView => KafkaEvent::ProductViewed,
            BehaviorEventType::CartAdd => KafkaEvent::CartItemAdded,
            BehaviorEventType::CartRemove => KafkaEvent::CartItemRemoved,
            default => null,
        };

        if ($kafkaEvent) {
            PublishKafkaEvent::dispatch($kafkaEvent, [
                'customer_id' => $request->user()->id,
                'product_id' => $validated['product_id'] ?? null,
                ...($validated['metadata'] ?? []),
            ])->onQueue('kafka');
        }
    }
}
