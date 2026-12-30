<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KbArticle;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketAssignmentRule;
use App\Models\TicketCannedResponse;
use App\Models\TicketCategory;
use App\Models\TicketRating;
use App\Models\TicketSlaPolicy;
use App\Models\User;
use App\Services\TicketService;
use App\Support\Analytics\Csv;
use App\Support\Analytics\Period;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TicketController extends Controller
{
    /**
     * คำนำหน้า key ในตาราง settings — กันชนกับกลุ่มอื่นที่ใช้ตารางเดียวกัน
     */
    private const TICKET_SETTING_PREFIX = 'tickets.';

    /**
     * สคีมาการตั้งค่าระบบ Ticket: key => [ชนิด, ค่าเริ่มต้น]
     *
     * เก็บไว้ที่เดียวเพื่อให้ settings() (อ่าน) กับ updateSettings() (เขียน)
     * ใช้รายการเดียวกันเสมอ — เพิ่มฟิลด์ใหม่แก้ที่นี่จุดเดียว
     */
    private const TICKET_SETTINGS = [
        'default_priority' => ['string', 'medium'],
        'auto_assign_enabled' => ['boolean', true],
        'sla_enabled' => ['boolean', true],
        'allow_user_reopen' => ['boolean', true],
        'notify_admin_new_ticket' => ['boolean', true],
        'notify_user_reply' => ['boolean', true],
        'notify_user_status_change' => ['boolean', true],
        'notify_sla_breach' => ['boolean', true],
        'max_file_size' => ['integer', 10],
        'allowed_extensions' => ['string', 'jpg,jpeg,png,gif,pdf,doc,docx,txt,zip'],
        'scan_uploads' => ['boolean', false],
        'suggest_kb_articles' => ['boolean', true],
        'public_kb_access' => ['boolean', true],
        'business_hours_start' => ['string', '09:00'],
        'business_hours_end' => ['string', '18:00'],
        'working_days' => ['json', [1, 2, 3, 4, 5]],
    ];

    protected $ticketService;

    public function __construct(TicketService $ticketService)
    {
        $this->ticketService = $ticketService;
    }

    /**
     * Display all tickets
     */
    public function index(Request $request)
    {
        $filters = [
            'status' => $request->input('status'),
            'priority' => $request->input('priority'),
            'category_id' => $request->input('category_id'),
            'assigned_to' => $request->input('assigned_to'),
            'search' => $request->input('search'),
            'unassigned' => $request->input('unassigned'),
            'overdue' => $request->boolean('overdue'),
        ];

        $tickets = $this->ticketService->getFilteredTickets($filters)->paginate(20)->withQueryString();
        $stats = $this->ticketService->getStatistics();
        $categories = TicketCategory::active()->ordered()->get();
        $staffUsers = User::where('is_super_admin', true)
            ->orWhere('role', 'admin')
            ->orWhere('role', 'moderator')
            ->get();

        return view('admin.tickets.index', compact('tickets', 'filters', 'stats', 'categories', 'staffUsers'));
    }

    /**
     * Show ticket details
     */
    public function show($id)
    {
        $ticket = Ticket::with(['user', 'assignedTo', 'category', 'replies.user'])
            ->findOrFail($id);

        $staffUsers = User::where('is_super_admin', true)
            ->orWhere('role', 'admin')
            ->orWhere('role', 'moderator')
            ->get();

        $categories = TicketCategory::active()->ordered()->get();

        return view('admin.tickets.show', compact('ticket', 'staffUsers', 'categories'));
    }

    /**
     * Add reply to ticket
     */
    public function reply(Request $request, $id)
    {
        $request->validate([
            'message' => 'required|string',
            'is_internal_note' => 'boolean',
        ]);

        try {
            $ticket = Ticket::findOrFail($id);

            $this->ticketService->addReply($ticket, [
                'user_id' => auth()->id(),
                'message' => $request->input('message'),
                'is_internal_note' => $request->input('is_internal_note', false),
            ]);

            return redirect()->route('admin.tickets.show', $id)
                ->with('success', 'เพิ่มข้อความตอบกลับเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Assign ticket to user
     */
    public function assign(Request $request, $id)
    {
        $request->validate([
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        try {
            $ticket = Ticket::findOrFail($id);
            $this->ticketService->assignTicket($ticket, $request->input('assigned_to'));

            return redirect()->route('admin.tickets.show', $id)
                ->with('success', 'มอบหมายตั๋วเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Update ticket status
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:open,in_progress,waiting_customer,resolved,closed',
            'resolution_notes' => 'nullable|string',
        ]);

        try {
            $ticket = Ticket::findOrFail($id);
            $this->ticketService->changeStatus(
                $ticket,
                $request->input('status'),
                $request->input('resolution_notes')
            );

            return redirect()->route('admin.tickets.show', $id)
                ->with('success', 'อัปเดตสถานะตั๋วเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Update ticket priority
     */
    public function updatePriority(Request $request, $id)
    {
        $request->validate([
            'priority' => 'required|in:low,medium,high,critical',
        ]);

        try {
            $ticket = Ticket::findOrFail($id);
            $this->ticketService->updatePriority($ticket, $request->input('priority'));

            return redirect()->route('admin.tickets.show', $id)
                ->with('success', 'อัปเดตความสำคัญเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Update ticket category
     */
    public function updateCategory(Request $request, $id)
    {
        $request->validate([
            'category_id' => 'required|exists:ticket_categories,id',
        ]);

        try {
            $ticket = Ticket::findOrFail($id);
            $ticket->update(['category_id' => $request->input('category_id')]);

            return redirect()->route('admin.tickets.show', $id)
                ->with('success', 'อัปเดตหมวดหมู่เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Delete ticket
     */
    public function destroy($id)
    {
        try {
            $ticket = Ticket::findOrFail($id);
            $ticket->delete();

            return redirect()->route('admin.tickets.index')
                ->with('success', 'ลบตั๋วเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Manage ticket categories
     */
    public function categories()
    {
        // ⚠️ ต้อง withCount('tickets') ไม่งั้นคอลัมน์ "จำนวน Ticket" ในหน้ารายการ
        //    จะอ่าน $category->tickets_count ไม่เจอ แล้วโชว์ 0 ทุกแถวตลอด
        $categories = TicketCategory::withCount('tickets')->orderBy('sort_order')->get();

        return view('admin.tickets.categories', compact('categories'));
    }

    /**
     * Store new category
     */
    public function storeCategory(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string',
            'description' => 'nullable|string',
            'color' => 'required|string',
        ]);

        try {
            TicketCategory::create([
                'name' => $request->input('name'),
                'icon' => $request->input('icon'),
                'description' => $request->input('description'),
                'color' => $request->input('color'),
                'sort_order' => TicketCategory::max('sort_order') + 1,
            ]);

            return redirect()->route('admin.tickets.categories.index')
                ->with('success', 'เพิ่มหมวดหมู่เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Update category
     */
    public function updateCategoryData(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string',
            'description' => 'nullable|string',
            'color' => 'required|string',
            'is_active' => 'boolean',
        ]);

        try {
            $category = TicketCategory::findOrFail($id);
            $category->update($request->only(['name', 'icon', 'description', 'color', 'is_active']));

            return redirect()->route('admin.tickets.categories.index')
                ->with('success', 'อัปเดตหมวดหมู่เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Delete category
     */
    public function destroyCategory($id)
    {
        try {
            $category = TicketCategory::findOrFail($id);

            // Check if category has tickets
            if ($category->tickets()->count() > 0) {
                return redirect()->back()->with('error', 'ไม่สามารถลบหมวดหมู่ที่มีตั๋วอยู่ได้');
            }

            $category->delete();

            return redirect()->route('admin.tickets.categories.index')
                ->with('success', 'ลบหมวดหมู่เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    // ==================== NEW METHODS ====================

    /**
     * สถิติตั๋ว (ลิงก์เดิมที่มี date_from กับ date_to ยังใช้ได้)
     */
    public function analytics(Request $request)
    {
        if (! $request->query('period') && $request->query('date_from')) {
            $request->query->add(['start_date' => $request->query('date_from'), 'end_date' => $request->query('date_to')]);
        }
        $period = Period::fromRequest($request);
        $now = $this->ticketService->analytics($period);
        $before = $this->ticketService->analytics($period, true);

        if ($request->query('export') === 'csv') {
            return Csv::download('tickets', $period, [Csv::bucketTitle($period), 'ตั๋วที่เปิด'], array_map(null, array_keys($now['buckets']), $now['buckets']));
        }

        return view('admin.tickets.analytics', compact('period', 'now', 'before'));
    }

    /**
     * View ratings
     */
    public function ratings(Request $request)
    {
        $ratings = TicketRating::with(['ticket', 'user'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $stats = TicketRating::getStatistics();

        return view('admin.tickets.ratings', compact('ratings', 'stats'));
    }

    /**
     * Merge tickets
     */
    public function merge(Request $request, $id)
    {
        $request->validate([
            'target_ticket_id' => 'required|exists:tickets,id',
        ]);

        try {
            $sourceTicket = Ticket::findOrFail($id);
            $targetTicket = Ticket::findOrFail($request->input('target_ticket_id'));

            $this->ticketService->mergeTickets($sourceTicket, $targetTicket);

            return redirect()->route('admin.tickets.show', $targetTicket->id)
                ->with('success', 'รวมตั๋วเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Link tickets
     */
    public function link(Request $request, $id)
    {
        $request->validate([
            'related_ticket_id' => 'required|exists:tickets,id',
            'relationship_type' => 'required|in:related,duplicate,blocks,blocked_by',
            'note' => 'nullable|string',
        ]);

        try {
            $ticket = Ticket::findOrFail($id);
            $relatedTicket = Ticket::findOrFail($request->input('related_ticket_id'));

            $this->ticketService->linkTickets(
                $ticket,
                $relatedTicket,
                $request->input('relationship_type'),
                $request->input('note')
            );

            return redirect()->route('admin.tickets.show', $id)
                ->with('success', 'เชื่อมโยงตั๋วเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    // ==================== CANNED RESPONSES ====================

    /**
     * Manage canned responses
     */
    public function cannedResponses()
    {
        $responses = TicketCannedResponse::with('creator')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        $categories = TicketCategory::active()->ordered()->get();

        return view('admin.tickets.canned-responses', compact('responses', 'categories'));
    }

    /**
     * Store canned response
     */
    public function storeCannedResponse(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'shortcode' => 'required|string|max:50|unique:ticket_canned_responses,shortcode',
            'content' => 'required|string',
            'category_id' => 'nullable|exists:ticket_categories,id',
            'tags' => 'nullable|string|max:500',
            'is_public' => 'boolean',
        ]);

        try {
            TicketCannedResponse::create([
                'title' => $request->input('title'),
                'shortcode' => $request->input('shortcode'),
                'content' => $request->input('content'),
                'category_id' => $request->input('category_id'),
                'tags' => $request->input('tags'),
                'is_public' => $request->input('is_public', true),
                'created_by' => auth()->id(),
                'sort_order' => TicketCannedResponse::max('sort_order') + 1,
            ]);

            return redirect()->route('admin.tickets.canned-responses.index')
                ->with('success', 'เพิ่มข้อความสำเร็จรูปเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Update canned response
     */
    public function updateCannedResponse(Request $request, $id)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'shortcode' => 'required|string|max:50|unique:ticket_canned_responses,shortcode,'.$id,
            'content' => 'required|string',
            'category_id' => 'nullable|exists:ticket_categories,id',
            'tags' => 'nullable|string|max:500',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ]);

        try {
            $response = TicketCannedResponse::findOrFail($id);
            $response->update($request->only(['title', 'shortcode', 'content', 'category_id', 'tags', 'is_public', 'is_active']));

            return redirect()->route('admin.tickets.canned-responses.index')
                ->with('success', 'อัปเดตข้อความสำเร็จรูปเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Delete canned response
     */
    public function destroyCannedResponse($id)
    {
        try {
            $response = TicketCannedResponse::findOrFail($id);
            $response->delete();

            return redirect()->route('admin.tickets.canned-responses.index')
                ->with('success', 'ลบข้อความสำเร็จรูปเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    // ==================== SLA POLICIES ====================

    /**
     * Manage SLA policies
     */
    public function slaPolicies()
    {
        $policies = TicketSlaPolicy::with('category')
            ->orderBy('sort_order')
            ->get();

        $categories = TicketCategory::active()->ordered()->get();

        return view('admin.tickets.sla-policies', compact('policies', 'categories'));
    }

    /**
     * Store SLA policy
     */
    public function storeSlaPolicy(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'first_response_time' => 'required|integer|min:1',
            'resolution_time' => 'required|integer|min:1',
            'category_id' => 'nullable|exists:ticket_categories,id',
            'priority' => 'nullable|in:low,medium,high,critical',
            'business_hours_only' => 'boolean',
            'business_hours' => 'nullable|array',
        ]);

        try {
            TicketSlaPolicy::create([
                'name' => $request->input('name'),
                'description' => $request->input('description'),
                'first_response_time' => $request->input('first_response_time'),
                'resolution_time' => $request->input('resolution_time'),
                'category_id' => $request->input('category_id'),
                'priority' => $request->input('priority'),
                'business_hours_only' => $request->input('business_hours_only', false),
                'business_hours' => $request->input('business_hours'),
                'sort_order' => TicketSlaPolicy::max('sort_order') + 1,
            ]);

            return redirect()->route('admin.tickets.sla-policies.index')
                ->with('success', 'เพิ่ม SLA Policy เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Update SLA policy
     */
    public function updateSlaPolicy(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'first_response_time' => 'required|integer|min:1',
            'resolution_time' => 'required|integer|min:1',
            'category_id' => 'nullable|exists:ticket_categories,id',
            'priority' => 'nullable|in:low,medium,high,critical',
            'business_hours_only' => 'boolean',
            'business_hours' => 'nullable|array',
            'is_active' => 'boolean',
        ]);

        try {
            $policy = TicketSlaPolicy::findOrFail($id);
            $policy->update($request->all());

            return redirect()->route('admin.tickets.sla-policies.index')
                ->with('success', 'อัปเดต SLA Policy เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Delete SLA policy
     */
    public function destroySlaPolicy($id)
    {
        try {
            $policy = TicketSlaPolicy::findOrFail($id);
            $policy->delete();

            return redirect()->route('admin.tickets.sla-policies.index')
                ->with('success', 'ลบ SLA Policy เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    // ==================== ASSIGNMENT RULES ====================

    /**
     * Manage assignment rules
     */
    public function assignmentRules()
    {
        $rules = TicketAssignmentRule::with(['category', 'specificUser'])
            ->ordered()
            ->get();

        $categories = TicketCategory::active()->ordered()->get();
        $staffUsers = User::where('is_super_admin', true)
            ->orWhere('role', 'admin')
            ->orWhere('role', 'moderator')
            ->get();

        return view('admin.tickets.assignment-rules', compact('rules', 'categories', 'staffUsers'));
    }

    /**
     * Store assignment rule
     */
    public function storeAssignmentRule(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'nullable|exists:ticket_categories,id',
            'priority_filter' => 'nullable|in:low,medium,high,critical',
            'assign_to_user_id' => 'required|exists:users,id',
            'priority' => 'required|integer|min:1',
        ]);

        try {
            TicketAssignmentRule::create($this->ruleData($request));

            return redirect()->route('admin.tickets.assignment-rules.index')
                ->with('success', 'เพิ่มกฎการมอบหมายเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Update assignment rule
     */
    public function updateAssignmentRule(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'nullable|exists:ticket_categories,id',
            'priority_filter' => 'nullable|in:low,medium,high,critical',
            'assign_to_user_id' => 'required|exists:users,id',
            'priority' => 'required|integer|min:1',
            'is_active' => 'boolean',
        ]);

        try {
            $rule = TicketAssignmentRule::findOrFail($id);
            $rule->update($this->ruleData($request));

            return redirect()->route('admin.tickets.assignment-rules.index')
                ->with('success', 'อัปเดตกฎการมอบหมายเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Delete assignment rule
     */
    public function destroyAssignmentRule($id)
    {
        try {
            $rule = TicketAssignmentRule::findOrFail($id);
            $rule->delete();

            return redirect()->route('admin.tickets.assignment-rules.index')
                ->with('success', 'ลบกฎการมอบหมายเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Toggle assignment rule
     */
    public function toggleAssignmentRule($id)
    {
        try {
            $rule = TicketAssignmentRule::findOrFail($id);
            $rule->update(['is_active' => ! $rule->is_active]);

            return redirect()->route('admin.tickets.assignment-rules.index')
                ->with('success', 'เปลี่ยนสถานะกฎการมอบหมายเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    // ==================== KB ARTICLES ====================

    /**
     * Manage KB articles
     */
    public function kbArticles()
    {
        $articles = KbArticle::with('category')
            ->orderBy('view_count', 'desc')
            ->paginate(20);

        $categories = TicketCategory::active()->ordered()->get();

        // ตัวเลขสรุปนับทั้งคลัง ไม่ใช่เฉพาะหน้าที่แสดง
        $totals = [
            'views' => (int) KbArticle::sum('view_count'),
            'helpful' => (int) KbArticle::sum('helpful_count'),
        ];

        return view('admin.tickets.kb-articles', compact('articles', 'categories', 'totals'));
    }

    /**
     * Create KB article
     */
    public function createKbArticle()
    {
        $categories = TicketCategory::active()->ordered()->get();

        return view('admin.tickets.kb-article-form', compact('categories'));
    }

    /**
     * Store KB article
     */
    public function storeKbArticle(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'category_id' => 'nullable|exists:ticket_categories,id',
            'tags' => 'nullable|string|max:500',
            'is_public' => 'boolean',
        ]);

        try {
            KbArticle::create($this->articleData($request) + ['author_id' => auth()->id()]);

            return redirect()->route('admin.tickets.kb-articles.index')
                ->with('success', 'เพิ่มบทความเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Edit KB article
     */
    public function editKbArticle($id)
    {
        $article = KbArticle::findOrFail($id);
        $categories = TicketCategory::active()->ordered()->get();

        return view('admin.tickets.kb-article-form', compact('article', 'categories'));
    }

    /**
     * Update KB article
     */
    public function updateKbArticle(Request $request, $id)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'category_id' => 'nullable|exists:ticket_categories,id',
            'tags' => 'nullable|string|max:500',
            'is_public' => 'boolean',
        ]);

        try {
            $article = KbArticle::findOrFail($id);
            $article->update($this->articleData($request, $article));

            return redirect()->route('admin.tickets.kb-articles.index')
                ->with('success', 'อัปเดตบทความเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Delete KB article
     */
    public function destroyKbArticle($id)
    {
        try {
            $article = KbArticle::findOrFail($id);
            $article->delete();

            return redirect()->route('admin.tickets.kb-articles.index')
                ->with('success', 'ลบบทความเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * Toggle KB article visibility
     */
    public function toggleKbArticle($id)
    {
        try {
            $article = KbArticle::findOrFail($id);
            $article->update($this->visibility(! $article->is_public, $article));

            return redirect()->route('admin.tickets.kb-articles.index')
                ->with('success', 'เปลี่ยนสถานะบทความเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    // ==================== SETTINGS ====================

    /**
     * Ticket system settings
     */
    public function settings()
    {
        // อ่านค่าจริงจากตาราง settings (กลุ่ม tickets) — ถ้ายังไม่เคยบันทึกจะได้ค่า default
        $settings = [];
        foreach (self::TICKET_SETTINGS as $key => [$type, $default]) {
            $settings[$key] = Setting::get(self::TICKET_SETTING_PREFIX.$key, $default);
        }

        // working_days เก็บเป็น json — กันกรณีค่าเก่าเพี้ยนให้กลับไปใช้ default
        if (! is_array($settings['working_days'])) {
            $settings['working_days'] = self::TICKET_SETTINGS['working_days'][1];
        }
        $settings['working_days'] = array_map('intval', $settings['working_days']);

        return view('admin.tickets.settings', compact('settings'));
    }

    /**
     * Update settings
     *
     * ⚠️ ของเดิมเมธอดนี้ "ว่างเปล่า" แต่ redirect พร้อมข้อความ
     *    "อัปเดตการตั้งค่าเรียบร้อยแล้ว" — แอดมินกดบันทึกแล้วเห็นว่าสำเร็จ
     *    แต่ไม่มีอะไรถูกเก็บเลย พอ refresh ค่าก็กลับไปเป็นค่า hardcode ในหน้า
     */
    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'default_priority' => 'required|in:low,medium,high,critical',
            'max_file_size' => 'required|integer|min:1|max:100',
            'allowed_extensions' => 'required|string|max:500',
            'business_hours_start' => 'required|date_format:H:i',
            'business_hours_end' => 'required|date_format:H:i|after:business_hours_start',
            'working_days' => 'nullable|array',
            'working_days.*' => 'integer|min:1|max:7',
        ], [
            'business_hours_end.after' => 'เวลาปิดทำการต้องหลังเวลาเปิดทำการ',
        ]);

        try {
            foreach (self::TICKET_SETTINGS as $key => [$type, $default]) {
                $value = match ($type) {
                    // checkbox ที่ไม่ติ๊กจะไม่ถูกส่งมาเลย → ต้องอ่านเป็น false ไม่ใช่ค่าเดิม
                    'boolean' => $request->boolean($key) ? '1' : '0',
                    'json' => json_encode(array_values(array_map('intval', $validated['working_days'] ?? []))),
                    'integer' => (string) ($validated[$key] ?? $default),
                    default => (string) ($validated[$key] ?? $default),
                };

                Setting::set(self::TICKET_SETTING_PREFIX.$key, $value, $type, 'tickets');
            }

            return redirect()->route('admin.tickets.settings')
                ->with('success', 'อัปเดตการตั้งค่าเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return $this->failed($e);
        }
    }

    /**
     * แปลงฟอร์มกฎมอบหมายเป็นคอลัมน์จริงของตาราง
     *
     * ฟอร์มใช้คำว่า priority = ลำดับการตรวจ แต่ในตาราง priority คือเงื่อนไขความสำคัญของ Ticket
     *
     * @return array<string, mixed>
     */
    private function ruleData(Request $request): array
    {
        return [
            'name' => $request->input('name'),
            'category_id' => $request->input('category_id'),
            'priority' => $request->input('priority_filter'),
            'strategy' => 'specific_user',
            'specific_user_id' => $request->input('assign_to_user_id'),
            'sort_order' => $request->input('priority'),
        ];
    }

    /**
     * แปลงฟอร์มบทความเป็นคอลัมน์จริงของตาราง (แท็กเก็บใน keywords, สาธารณะ = เผยแพร่แล้ว)
     *
     * @return array<string, mixed>
     */
    private function articleData(Request $request, ?KbArticle $article = null): array
    {
        $tags = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $request->input('tags'))), 'strlen')));

        return [
            'title' => $request->input('title'),
            'content' => $request->input('content'),
            'category_id' => $request->input('category_id'),
            'keywords' => $tags ?: null,
        ] + $this->visibility($request->boolean('is_public', true), $article);
    }

    /**
     * สถานะเผยแพร่ของบทความ — คงวันเผยแพร่ครั้งแรกไว้
     *
     * @return array<string, mixed>
     */
    private function visibility(bool $public, ?KbArticle $article = null): array
    {
        return [
            'status' => $public ? 'published' : 'draft',
            'published_at' => $article?->published_at ?? ($public ? now() : null),
        ];
    }

    /**
     * ทำรายการไม่สำเร็จ: เก็บรายละเอียดไว้ใน log ไม่ส่งข้อความ SQL ให้คนใช้งานเห็น
     */
    private function failed(Exception $e): RedirectResponse
    {
        Log::error('จัดการ Ticket ไม่สำเร็จ', ['route' => request()->route()?->getName(), 'error' => $e->getMessage()]);

        return redirect()->back()->withInput()->with('error', 'ทำรายการไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
    }
}
