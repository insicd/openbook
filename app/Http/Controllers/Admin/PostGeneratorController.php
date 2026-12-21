<?php

namespace App\Http\Controllers\Admin;

use App\Application\Queries\StatsQuery;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class PostGeneratorController extends Controller
{
    private const PERIODS = [7, 30, 90];

    public function __invoke(Request $request, StatsQuery $stats): Response
    {
        $groups = array_keys(StatsQuery::GENERATOR_GROUPS);
        $filters = $request->validate([
            'days' => ['sometimes', 'integer', Rule::in(self::PERIODS)],
            'group' => ['sometimes', 'string', Rule::in($groups)],
        ]);
        $days = (int) ($filters['days'] ?? 30);
        $group = $filters['group'] ?? 'software';
        $now = CarbonImmutable::now('UTC');
        $rows = $stats->postGenerators($now->subDays($days), $now->addSecond(), $group)
            ->simplePaginate(25)->appends($filters);

        return response()->view('admin.generators', [
            'periods' => self::PERIODS, 'groups' => $groups,
            'primaryField' => StatsQuery::GENERATOR_GROUPS[$group][0],
            'days' => $days, 'group' => $group, 'rows' => $rows,
        ])->header('Cache-Control', 'private, no-store');
    }
}
