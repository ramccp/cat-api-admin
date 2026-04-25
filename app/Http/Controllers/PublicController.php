<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Lead;
use App\Models\WebsiteBanner;
use App\Models\WebsiteModal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class PublicController extends Controller
{
    // ─── Health check ────────────────────────────────────────────────────────
    public function ping()
    {
        return response()->json([
            'success' => true,
            'service' => 'catcomputerpoint-api',
            'time'    => now()->toIso8601String(),
        ]);
    }

    // ─── List courses for website dropdown ──────────────────────────────────
    public function courses()
    {
        // Assume courses.status=1 means active if the column exists, otherwise
        // return everything.
        $query = Course::query();
        if (\Schema::hasColumn('courses', 'status')) {
            $query->where('status', 1);
        }
        $data = $query->orderBy('course_name')->get(['id', 'course_name']);

        return response()->json([
            'success' => true,
            'data'    => $data,
        ]);
    }

    // ─── Get currently-live banner ──────────────────────────────────────────
    public function banner()
    {
        $banner = WebsiteBanner::currentlyLive();
        if (!$banner) {
            return response()->json(['success' => true, 'data' => null]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id'          => $banner->id,
                'text'        => $banner->text,
                'link'        => $banner->link,
                'link_label'  => $banner->link_label,
                'bg_color'    => $banner->bg_color,
                'text_color'  => $banner->text_color,
                'dismissible' => (bool) $banner->dismissible,
                'end_date'    => optional($banner->end_date)->toDateString(),
            ],
        ]);
    }

    // ─── Get currently-live modal ───────────────────────────────────────────
    public function modal()
    {
        $modal = WebsiteModal::currentlyLive();
        if (!$modal) {
            return response()->json(['success' => true, 'data' => null]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id'             => $modal->id,
                'title'          => $modal->title,
                'image_url'      => $modal->imageUrl(),
                'content'        => $modal->content,
                'cta_text'       => $modal->cta_text,
                'cta_link'       => $modal->cta_link,
                'show_frequency' => $modal->show_frequency,
                'end_date'       => optional($modal->end_date)->toDateString(),
            ],
        ]);
    }

    // ─── Submit a demo-booking lead from the public website ─────────────────
    // Creates a row in the shared `leads` table with source='website'.
    public function submitLead(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'                 => 'required|string|max:100',
            'mobile'               => 'required|digits:10',
            'alt_mobile'           => 'nullable|digits:10',
            'email'                => 'nullable|email|max:100',
            'interested_course_id' => 'nullable|integer|exists:courses,id',
            'message'              => 'nullable|string|max:2000',
            'source'               => 'nullable|in:website,google_ads,facebook,instagram,referral,other',
            'utm_source'           => 'nullable|string|max:100',
            'utm_campaign'         => 'nullable|string|max:100',
            'recaptcha_token'      => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        // Optional reCAPTCHA verification (skipped if secret not configured).
        $secret = config('services.recaptcha.secret');
        if ($secret) {
            $token = $data['recaptcha_token'] ?? null;
            if (!$token) {
                return response()->json([
                    'success' => false,
                    'message' => 'reCAPTCHA token is required.',
                ], 422);
            }
            try {
                $resp = Http::asForm()->timeout(5)->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret'   => $secret,
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ])->json();
                if (!($resp['success'] ?? false)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'reCAPTCHA verification failed.',
                    ], 422);
                }
                // v3 score check — skip for v2 where no 'score' is returned.
                if (isset($resp['score']) && $resp['score'] < (float) config('services.recaptcha.min_score', 0.5)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Submission looks automated. Please try again.',
                    ], 422);
                }
            } catch (\Throwable $e) {
                Log::warning('reCAPTCHA check failed', ['error' => $e->getMessage()]);
                // Fail-open on infra errors rather than blocking the user.
            }
        }

        // Dedup: if the same (mobile, course) has an open non-terminal lead
        // from the last 6 hours, update it instead of creating a new one.
        $terminal = ['not_interested', 'lost', 'joined_regular'];
        $existing = Lead::where('mobile', $data['mobile'])
            ->where('interested_course_id', $data['interested_course_id'] ?? null)
            ->whereNotIn('status', $terminal)
            ->where('created_at', '>=', now()->subHours(6))
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            $existing->name  = $data['name'];
            $existing->email = $data['email'] ?? $existing->email;
            $existing->alt_mobile = $data['alt_mobile'] ?? $existing->alt_mobile;
            // Append new message if any; keep old notes on top.
            if (!empty($data['message'])) {
                $existing->notes = trim(($existing->notes ? $existing->notes . "\n---\n" : '')
                    . "[" . now()->toDateTimeString() . "] " . $data['message']);
            }
            $existing->save();

            return response()->json([
                'success' => true,
                'lead_id' => $existing->id,
                'deduped' => true,
                'message' => "Thank you — we'll call you shortly.",
            ]);
        }

        $notes = '';
        if (!empty($data['message']))      $notes .= $data['message'];
        if (!empty($data['utm_source']))   $notes .= "\nUTM source: {$data['utm_source']}";
        if (!empty($data['utm_campaign'])) $notes .= "\nUTM campaign: {$data['utm_campaign']}";

        $lead = new Lead();
        $lead->name                 = $data['name'];
        $lead->mobile               = $data['mobile'];
        $lead->alt_mobile           = $data['alt_mobile'] ?? null;
        $lead->email                = $data['email'] ?? null;
        $lead->interested_course_id = $data['interested_course_id'] ?? null;
        $lead->source               = $data['source'] ?? 'website';
        $lead->inquiry_date         = now()->toDateString();
        $lead->status               = 'new';
        $lead->priority             = 'medium';
        $lead->notes                = $notes ?: null;
        $lead->created_by_user_id   = 0; // 0 = public API (no authenticated admin)
        $lead->save();

        return response()->json([
            'success' => true,
            'lead_id' => $lead->id,
            'message' => "Thank you — we'll call you shortly.",
        ]);
    }

    // ─── Admin-token protected: list recent leads ───────────────────────────
    public function listLeads(Request $request)
    {
        $limit  = min((int) $request->query('limit', 50), 500);
        $status = $request->query('status');
        $q = Lead::query();
        if ($status) {
            $q->where('status', $status);
        }
        $rows = $q->orderByDesc('id')->limit($limit)->get([
            'id', 'name', 'mobile', 'alt_mobile', 'email',
            'interested_course_id', 'source', 'inquiry_date',
            'status', 'priority', 'next_follow_up_date',
            'created_at',
        ]);

        return response()->json([
            'success' => true,
            'count'   => $rows->count(),
            'data'    => $rows,
        ]);
    }
}
