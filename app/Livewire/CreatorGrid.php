<?php

namespace App\Livewire;

use App\Models\CreatorProfile;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Creator grid with live sort tabs. Used twice:
 *  - homepage "Top creators this week" (compact, 5 cards, no filters)
 *  - /creators discover page (full, filters + pagination, state kept in the URL)
 * Ranking is local rule-based scoring on our own data: no paid AI APIs.
 */
class CreatorGrid extends Component
{
    use WithPagination;

    public const SORTS = [
        'trending' => 'Trending',
        'booked' => 'Most booked',
        'rising' => 'Rising',
        'score' => 'Best TrendScore',
    ];

    public bool $full = false;

    public int $limit = 5;

    #[Url(except: 'trending')]
    public string $sort = 'trending';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $q = '';

    public function setSort(string $sort): void
    {
        $this->sort = array_key_exists($sort, self::SORTS) ? $sort : 'trending';
        $this->resetPage();
    }

    public function setCategory(string $category): void
    {
        $this->category = array_key_exists($category, config('trendstar.categories')) ? $category : '';
        $this->resetPage();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = CreatorProfile::query()
            ->with('user')
            ->inCategory($this->category ?: null)
            ->search($this->full ? trim($this->q) : null)
            ->boostedFirst();

        match ($this->sort) {
            'booked' => $query->orderByDesc('completed_deals'),
            'rising' => $query->orderByDesc('engagement_rate'),
            'score' => $query->orderByDesc('trend_score'),
            // Default sort is effective recent views: avg_views_last_10
            // when > 0, else the legacy avg_views (same fallback as
            // CreatorProfile::effectiveAvgViews). The CASE is a fixed
            // literal, never user input.
            default => $query->orderByRaw('CASE WHEN avg_views_last_10 > 0 THEN avg_views_last_10 ELSE avg_views END DESC'),
        };
        $query->orderBy('id');

        return view('livewire.creator-grid', [
            'creators' => $this->full ? $query->paginate(15) : $query->take($this->limit)->get(),
            'total' => CreatorProfile::count(),
            'sorts' => self::SORTS,
        ]);
    }
}
