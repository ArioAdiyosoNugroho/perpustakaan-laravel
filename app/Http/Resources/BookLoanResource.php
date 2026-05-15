<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookLoanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'loan_code'    => $this->loan_code,
            'status'       => $this->status,
            'status_label' => $this->status_label,

            // Tanggal
            'loan_date'          => $this->loan_date?->format('d M Y'),
            'due_date'           => $this->due_date?->format('d M Y'),
            'return_date'        => $this->return_date?->format('d M Y'),
            'actual_return_date' => $this->actual_return_date?->format('d M Y'),
            'approved_at'        => $this->approved_at?->format('d M Y H:i'),
            'rejected_at'        => $this->rejected_at?->format('d M Y H:i'),

            // Denda & keterlambatan
            'overdue_days'    => $this->overdue_days,
            'is_overdue'      => $this->is_overdue,
            'days_remaining'  => $this->days_remaining,
            'fine_amount'     => $this->fine_amount,
            'fine_paid'       => $this->fine_paid,
            'fine_formatted'  => 'Rp ' . number_format($this->fine_amount, 0, ',', '.'),

            // Catatan
            'user_notes'  => $this->user_notes,
            'admin_notes' => $this->admin_notes,

            // Relasi buku
            'book' => $this->when($this->relationLoaded('book'), fn() => [
                'id'              => $this->book?->id,
                'title'           => $this->book?->title,
                'cover_url'       => $this->book?->cover_url,
                'slug'            => $this->book?->slug,
                'loan_duration_days' => $this->book?->loan_duration_days,
                'category'        => $this->book?->category?->name,
                'author'          => $this->book?->author?->name,
            ]),

            // Relasi user (admin view)
            'user' => $this->when($this->relationLoaded('user'), fn() => [
                'id'         => $this->user?->id,
                'name'       => $this->user?->name,
                'email'      => $this->user?->email,
                'avatar_url' => $this->user?->avatar_url,
            ]),

            // Admin yang approve
            'approved_by' => $this->when($this->relationLoaded('approvedBy'), fn() => [
                'id'   => $this->approvedBy?->id,
                'name' => $this->approvedBy?->name,
            ]),

            'created_at' => $this->created_at?->diffForHumans(),
        ];
    }
}
