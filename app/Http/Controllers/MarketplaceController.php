<?php

namespace App\Http\Controllers;

use App\Models\AiBotProfile;
use App\Models\BotRental;
use App\Services\RentalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MarketplaceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->except(['index', 'show']);
    }

    /**
     * Display marketplace - browse available bots
     */
    public function index(Request $request)
    {
        $query = AiBotProfile::query()
            ->where('is_active', true)
            ->where('is_rentable', true)
            ->with(['owner', 'provider']);

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('personality', 'like', "%{$search}%");
            });
        }

        // Rental type filter
        if ($request->filled('rental_type')) {
            if ($request->rental_type === 'monthly') {
                $query->whereNotNull('rental_price_per_month');
            } elseif ($request->rental_type === 'per_message') {
                $query->whereNotNull('rental_price_per_message');
            }
        }

        // Price range filter
        if ($request->filled('min_price')) {
            $query->where(function ($q) use ($request) {
                $q->where('rental_price_per_month', '>=', $request->min_price)
                    ->orWhere('rental_price_per_message', '>=', $request->min_price);
            });
        }

        if ($request->filled('max_price')) {
            $query->where(function ($q) use ($request) {
                $q->where('rental_price_per_month', '<=', $request->max_price)
                    ->orWhere('rental_price_per_message', '<=', $request->max_price);
            });
        }

        // Provider filter (using provider as category)
        if ($request->filled('provider')) {
            $query->where('provider_id', $request->provider);
        }

        // Sort
        $sortBy = $request->get('sort_by', 'created_at');
        $sortDir = $request->get('sort_dir', 'desc');

        switch ($sortBy) {
            case 'price_low':
                $query->orderBy('rental_price_per_month', 'asc');
                break;
            case 'price_high':
                $query->orderBy('rental_price_per_month', 'desc');
                break;
            case 'popular':
                $query->withCount('rentals')->orderBy('rentals_count', 'desc');
                break;
            case 'newest':
                $query->orderBy('created_at', 'desc');
                break;
            default:
                $query->orderBy($sortBy, $sortDir);
        }

        $bots = $query->paginate(12)->withQueryString();

        // Get providers for filter (using providers as categories)
        $providers = \App\Models\AiProvider::whereHas('botProfiles', function ($q) {
            $q->where('is_rentable', true)->where('is_active', true);
        })->get();

        return view('marketplace.index', compact('bots', 'providers'));
    }

    /**
     * Show bot details
     */
    public function show($id)
    {
        $bot = AiBotProfile::where('is_active', true)
            ->where('is_rentable', true)
            ->with(['owner', 'provider', 'knowledgeBases'])
            ->findOrFail($id);

        // Check if current user already rented this bot
        $existingRental = null;
        if (Auth::check()) {
            $existingRental = BotRental::where('bot_profile_id', $bot->id)
                ->where('renter_id', Auth::id())
                ->active()
                ->first();
        }

        // Get rental stats
        $rentalStats = [
            'total_rentals' => $bot->rentals()->count(),
            'active_rentals' => $bot->rentals()->active()->count(),
            'avg_rating' => 0, // TODO: Add rating system later
            'total_messages' => $bot->rentals()->sum('total_messages'),
        ];

        // Sample reviews (TODO: implement reviews system)
        $reviews = collect();

        return view('marketplace.show', compact('bot', 'existingRental', 'rentalStats', 'reviews'));
    }

    /**
     * ปิดการเช่าบอทไว้ก่อน (เจ้าของสั่ง 2026-12-25)
     */
    public function rent(): RedirectResponse
    {
        return back()->with('error', RentalService::CLOSED_MESSAGE);
    }

    /**
     * Show rental success page
     */
    public function rentSuccess($rentalId)
    {
        $rental = BotRental::with(['botProfile', 'renter'])
            ->where('renter_id', Auth::id())
            ->findOrFail($rentalId);

        return view('marketplace.rent-success', compact('rental'));
    }
}
