<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Models\BookLoan;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends ApiController
{
    // =================================================================
    // GET /api/dashboard
    // Dashboard utama untuk user (Home Screen Flutter)
    // =================================================================
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        // Buku terbaru (10)
        $latestBooks = Book::with(['category', 'author'])
                           ->active()
                           ->latest()
                           ->take(10)
                           ->get();

        // Buku populer (10)
        $popularBooks = Book::with(['category', 'author'])
                            ->active()
                            ->popular()
                            ->take(10)
                            ->get();

        // Buku unggulan/featured (carousel)
        $featuredBooks = Book::with(['category', 'author'])
                             ->active()
                             ->featured()
                             ->take(6)
                             ->get();

        // Kategori aktif + jumlah buku
        $categories = Category::withCount('activeBooks')
                               ->where('is_active', true)
                               ->orderBy('sort_order')
                               ->take(10)
                               ->get()
                               ->map(fn($c) => [
                                   'id'          => $c->id,
                                   'name'        => $c->name,
                                   'icon'        => $c->icon,
                                   'color'       => $c->color ?? '#6366f1',
                                   'books_count' => $c->active_books_count,
                               ]);

        // Statistik singkat user
        $userStats = null;
        $activeLoans = null;
        $unreadCount = 0;

        if ($user) {
            $userStats = [
                'total_loans'     => $user->loans()->count(),
                'active_loans'    => $user->activeLoans()->count(),
                'returned_loans'  => $user->loans()->where('status', 'returned')->count(),
                'total_bookmarks' => $user->bookmarks()->count(),
                'total_reviews'   => $user->reviews()->count(),
            ];

            $activeLoans = $user->activeLoans()
                                ->with('book:id,title,cover_image,slug')
                                ->get()
                                ->map(fn($l) => [
                                    'id'           => $l->id,
                                    'loan_code'    => $l->loan_code,
                                    'status'       => $l->status,
                                    'status_label' => $l->status_label,
                                    'due_date'     => $l->due_date?->format('d M Y'),
                                    'days_remaining' => $l->days_remaining,
                                    'is_overdue'   => $l->is_overdue,
                                    'book' => [
                                        'id'        => $l->book->id,
                                        'title'     => $l->book->title,
                                        'cover_url' => $l->book->cover_url,
                                    ],
                                ]);

            $unreadCount = $user->unreadNotifications()->count();
        }

        // Rekomendasi
        $recommended = $this->getRecommendations($user);

        return $this->success([
            'banner' => [
                'title'    => 'Selamat Datang di Perpustakaan Digital',
                'subtitle' => 'Temukan ribuan buku favoritmu',
            ],
            'featured_books'  => BookResource::collection($featuredBooks),
            'latest_books'    => BookResource::collection($latestBooks),
            'popular_books'   => BookResource::collection($popularBooks),
            'recommended'     => BookResource::collection($recommended),
            'categories'      => $categories,
            'user_stats'      => $userStats,
            'active_loans'    => $activeLoans,
            'unread_count'    => $unreadCount,
        ]);
    }

    // =================================================================
    // GET /api/admin/dashboard
    // Dashboard statistik lengkap untuk admin
    // =================================================================
    public function adminDashboard(Request $request): JsonResponse
    {
        if (!$request->user()->isAdmin()) return $this->forbidden();

        $today = today();

        // ---- Statistik Umum ----
        $stats = [
            'books' => [
                'total'     => Book::count(),
                'active'    => Book::where('is_active', true)->count(),
                'with_ebook'=> Book::where('has_ebook', true)->count(),
                'low_stock' => Book::where('available_stock', 0)->count(),
            ],
            'users' => [
                'total'    => User::where('role', 'user')->count(),
                'active'   => User::where('role', 'user')->where('is_active', true)->count(),
                'new_today'=> User::where('role', 'user')->whereDate('created_at', $today)->count(),
                'new_month'=> User::where('role', 'user')->where('created_at', '>=', $thisMonth)->count(),
            ],
            'loans' => [
                'total'           => BookLoan::count(),
                'pending'         => BookLoan::where('status', 'pending')->count(),
                'active'          => BookLoan::where('status', 'approved')->count(),
                'overdue'         => BookLoan::where('status', 'overdue')->count(),
                'returned'        => BookLoan::where('status', 'returned')->count(),
                'today'           => BookLoan::whereDate('created_at', $today)->count(),
                'this_month'      => BookLoan::where('created_at', '>=', $thisMonth)->count(),
                'pending_fines'   => BookLoan::where('fine_paid', false)->where('fine_amount', '>', 0)->sum('fine_amount'),
            ],
        ];

        // ---- Grafik pinjaman 12 bulan terakhir ----
        $loanChart = collect(range(11, 0))->map(function (int $monthsAgo) {
            $month = now()->copy()->startOfMonth()->subMonths($monthsAgo);

            return [
                'label' => $month->format('M Y'),
                'total' => BookLoan::whereBetween('created_at', [
                    $month->copy()->startOfMonth(),
                    $month->copy()->endOfMonth(),
                ])->count(),
            ];
        });

        // ---- Pending Loans (perlu di-approve) ----
        $pendingLoans = BookLoan::with(['book:id,title,cover_image', 'user:id,name,email'])
                                ->where('status', 'pending')
                                ->latest()
                                ->take(10)
                                ->get()
                                ->map(fn($l) => [
                                    'id'         => $l->id,
                                    'loan_code'  => $l->loan_code,
                                    'created_at' => $l->created_at->diffForHumans(),
                                    'user'  => ['id' => $l->user->id, 'name' => $l->user->name],
                                    'book'  => ['id' => $l->book->id, 'title' => $l->book->title],
                                ]);

        // ---- Overdue Loans ----
        $overdueLoans = BookLoan::with(['book:id,title', 'user:id,name,email'])
                                ->whereIn('status', ['approved', 'overdue'])
                                ->where('due_date', '<', $today)
                                ->orderBy('due_date')
                                ->take(10)
                                ->get()
                                ->map(fn($l) => [
                                    'id'           => $l->id,
                                    'loan_code'    => $l->loan_code,
                                    'due_date'     => $l->due_date->format('d M Y'),
                                    'overdue_days' => $today->diffInDays($l->due_date),
                                    'user' => ['id' => $l->user->id, 'name' => $l->user->name],
                                    'book' => ['id' => $l->book->id, 'title' => $l->book->title],
                                ]);

        // ---- Top 5 buku terpopuler ----
        $topBooks = Book::select('id', 'title', 'cover_image', 'loan_count', 'view_count', 'rating_avg')
                        ->orderBy('loan_count', 'desc')
                        ->take(5)
                        ->get()
                        ->map(fn($b) => [
                            'id'         => $b->id,
                            'title'      => $b->title,
                            'cover_url'  => $b->cover_url,
                            'loan_count' => $b->loan_count,
                            'view_count' => $b->view_count,
                            'rating_avg' => $b->rating_avg,
                        ]);

        // ---- Top kategori ----
        $topCategories = Category::with(['books:id,category_id,loan_count'])
            ->get()
            ->map(function (Category $category) {
                return [
                    'id'          => $category->id,
                    'name'        => $category->name,
                    'icon'        => $category->icon,
                    'total_loans' => $category->books->sum('loan_count'),
                ];
            })
            ->sortByDesc('total_loans')
            ->take(5)
            ->values();

        return $this->success([
            'stats'          => $stats,
            'pending_loans'  => $pendingLoans,
            'overdue_loans'  => $overdueLoans,
            'loan_chart'     => $loanChart,
            'top_books'      => $topBooks,
            'top_categories' => $topCategories,
        ]);
    }

    // =================================================================
    // Helper: Rekomendasi buku
    // =================================================================
    private function getRecommendations(?object $user): \Illuminate\Database\Eloquent\Collection
    {
        if ($user) {
            $favCategoryIds = $user->loans()
                                   ->join('books', 'book_loans.book_id', '=', 'books.id')
                                   ->pluck('books.category_id')
                                   ->filter()
                                   ->countBy()
                                   ->sortDesc()
                                   ->keys()
                                   ->take(3);

            if ($favCategoryIds->isNotEmpty()) {
                $books = Book::with(['category', 'author'])
                             ->active()
                             ->whereIn('category_id', $favCategoryIds)
                             ->topRated()
                             ->take(8)
                             ->get();
                if ($books->count() >= 4) return $books;
            }
        }

        return Book::with(['category', 'author'])->active()->topRated()->take(8)->get();
    }
}
