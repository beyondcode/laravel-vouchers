<?php

namespace BeyondCode\Vouchers\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'model_id',
        'model_type',
        'code',
        'data',
        'expires_at',
        'max_redeems'
    ];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'data' => 'collection',
        'expires_at' => 'date',
        'max_redeems' => 'integer',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->table = config('vouchers.table', 'vouchers');
    }

    /**
     * Get the users who redeemed this voucher.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function users()
    {
        return $this->belongsToMany(config('vouchers.user_model'), config('vouchers.relation_table'))->withPivot('redeemed_at');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\MorphTo
     */
    public function model()
    {
        return $this->morphTo();
    }

    /**
     * Check if code is expired.
     *
     * @return bool
     */
    public function isExpired()
    {
        return $this->expires_at ? Carbon::now()->gte($this->expires_at) : false;
    }

    /**
     * Check if code is not expired.
     *
     * @return bool
     */
    public function isNotExpired()
    {
        return ! $this->isExpired();
    }

    /**
     * How many times this voucher has been redeemed.
     */
    public function redemptionsCount(): int
    {
        return $this->users()->count();
    }

    /**
     * Whether this voucher has a redemption limit and it has been reached.
     * A null limit means the voucher can be redeemed by any number of
     * users (each user once), as before.
     */
    public function hasReachedRedemptionLimit(): bool
    {
        return $this->max_redeems !== null
            && $this->redemptionsCount() >= $this->max_redeems;
    }

    /**
     * How many redemptions are left, or null when there is no limit.
     */
    public function remainingRedemptions(): ?int
    {
        if ($this->max_redeems === null) {
            return null;
        }

        return max(0, $this->max_redeems - $this->redemptionsCount());
    }
}
