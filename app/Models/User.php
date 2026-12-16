<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'role',
        'staff_id',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isManager(): bool
    {
        return $this->role === 'staff';
    }

    public function isFrontOffice(): bool
    {
        if ($this->isAdmin()) return true;
        if ($this->isManager()) return false;
        if ($this->role === 'front_office') return true;
        return $this->staff && $this->staff->designation === 'Front Office';
    }

    public function isFrontOfficeOnly(): bool
    {
        if ($this->isAdmin() || $this->isManager()) return false;
        if ($this->role === 'front_office') return true;
        return $this->staff && strtolower($this->staff->designation ?? '') === 'front office';
    }

    public function isQc(): bool
    {
        if ($this->isAdmin()) return true;
        if ($this->isManager()) return false;
        if ($this->role === 'qc') return true;
        return $this->staff && $this->staff->designation === 'QC';
    }

    public function isService(): bool
    {
        if ($this->isAdmin()) return true;
        if ($this->role === 'service' || $this->isManager()) return true;
        return $this->staff && $this->staff->designation === 'Service';
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['staff', 'front_office', 'qc', 'service']);
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'admin' => 'Admin',
            'front_office' => 'Front Office',
            'qc' => 'QC Inspector',
            'service' => 'Service Tech',
            'staff' => 'Manager',
            default => ucfirst(str_replace('_', ' ', $this->role ?? 'Manager')),
        };
    }
}
