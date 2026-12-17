<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sense\BuildSenseReadingsOverviewAction;
use App\Http\Requests\Sense\ListSenseReadingsRequest;
use App\Http\Requests\Sense\ShowSenseReadingsOverviewRequest;
use App\Models\SensePoint;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;

class SenseOverviewController extends Controller
{
    public function show(ShowSenseReadingsOverviewRequest $request, int $sensePoint, BuildSenseReadingsOverviewAction $overview): JsonResponse
    {
        $tenantId = (int) Tenancy::id();
        $point = SensePoint::query()->where('tenant_id', $tenantId)->findOrFail($sensePoint);
        $this->authorize('view', $point);

        [$from, $until] = ListSenseReadingsRequest::bounds(
            (string) $request->validated('from'),
            (string) $request->validated('until'),
        );

        return $this->success($overview->handle(
            $tenantId,
            (int) $point->id,
            $from,
            $until,
            ShowSenseReadingsOverviewRequest::metric($request->validated('metric')),
        )->toArray());
    }
}
