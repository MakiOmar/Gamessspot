<?php

namespace App\Models;

use App\Models\Concerns\HasCatalogExtras;
use App\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 *
 *
 * @property int $id
 * @property string $title
 * @property string $code
 * @property string $full_price
 * @property string $ps4_primary_price
 * @property int $ps4_primary_status
 * @property string $ps4_secondary_price
 * @property int $ps4_secondary_status
 * @property string $ps4_offline_price
 * @property int $ps4_offline_status
 * @property string $ps5_primary_price
 * @property int $ps5_primary_status
 * @property string $ps5_offline_price
 * @property int $ps5_offline_status
 * @property string|null $ps4_image_url
 * @property string|null $ps5_image_url
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Account> $accounts
 * @property-read int|null $accounts_count
 * @method static \Database\Factories\GameFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|Game newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Game newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Game query()
 * @method static \Illuminate\Database\Eloquent\Builder|Game whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game whereFullPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs4ImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs4OfflinePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs4OfflineStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs4PrimaryPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs4PrimaryStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs4SecondaryPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs4SecondaryStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs5ImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs5OfflinePrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs5OfflineStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs5PrimaryPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game wherePs5PrimaryStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Game whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Game extends Model
{
    use HasFactory;
    use HasCatalogExtras;

    public const TYPE_GAME = 'game';
    public const TYPE_SUBSCRIPTION = 'subscription';

    public const PRODUCT_TYPES = [
        self::TYPE_GAME,
        self::TYPE_SUBSCRIPTION,
    ];

    public const CONSOLE_PLAYSTATION = 'playstation';
    public const CONSOLE_XBOX = 'xbox';

    public const CONSOLE_FAMILIES = [
        self::CONSOLE_PLAYSTATION,
        self::CONSOLE_XBOX,
    ];

    /** Uploaded covers and gallery images are scaled down to this width. */
    public const IMAGE_MAX_WIDTH = 500;

    // Define the fillable fields (excluding _token)
    protected $fillable = array(
        'title',
        'code',
        'product_type',
        'console_family',
        'is_featured',
        'display_order',
        'full_price',
        'xbox_signin_price',
        'xbox_signin_status',
        'xbox_home_price',
        'xbox_home_status',
        'ps4_primary_price',
        'ps4_secondary_price',
        'ps4_offline_price',
        'ps5_primary_price',
        'ps5_offline_price',
        'ps4_image_url',
        'ps5_image_url',
        'xbox_image_url',
        'ps4_primary_status',
        'ps4_secondary_status',
        'ps4_offline_status',
        'ps5_primary_status',
        'ps5_offline_status',
        'ps5_secondary_price',
        'ps5_secondary_status',
        'description',
        'excerpt',
    );

    protected $casts = [
        'is_featured' => 'boolean',
        'display_order' => 'integer',
        'ps4_primary_status' => 'boolean',
        'ps4_secondary_status' => 'boolean',
        'ps4_offline_status' => 'boolean',
        'ps5_primary_status' => 'boolean',
        'ps5_secondary_status' => 'boolean',
        'ps5_offline_status' => 'boolean',
        'xbox_signin_status' => 'boolean',
        'xbox_home_status' => 'boolean',
    ];

    /**
     * The accounts that belong to the game.
     */
    public function accounts()
    {
        return $this->hasMany(Account::class);
    }

    public function xboxAccounts()
    {
        return $this->hasMany(XboxAccount::class);
    }

    public function isXbox(): bool
    {
        return $this->console_family === self::CONSOLE_XBOX;
    }

    public function isPlayStation(): bool
    {
        return $this->console_family === self::CONSOLE_PLAYSTATION
            || $this->console_family === null
            || $this->console_family === '';
    }

    public function scopePlayStation($query)
    {
        return $query->where(function ($q) {
            $q->where('console_family', self::CONSOLE_PLAYSTATION)
                ->orWhereNull('console_family')
                ->orWhere('console_family', '');
        });
    }

    public function scopeXbox($query)
    {
        return $query->where('console_family', self::CONSOLE_XBOX);
    }

    public static function normalizeConsoleFamily(?string $family): string
    {
        $family = $family ?: self::CONSOLE_PLAYSTATION;

        return in_array($family, self::CONSOLE_FAMILIES, true)
            ? $family
            : self::CONSOLE_PLAYSTATION;
    }

    public function posProducts()
    {
        return $this->hasMany(GamePosProduct::class);
    }

    // In Game model
    public function specialPrices()
    {
        return $this->hasMany(SpecialPrice::class);
    }

    public function scopeOfProductType($query, string $productType)
    {
        return $query->where('product_type', $productType);
    }

    public function scopeGames($query)
    {
        return $query->where('product_type', self::TYPE_GAME);
    }

    public function scopeSubscriptions($query)
    {
        return $query->where('product_type', self::TYPE_SUBSCRIPTION);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function isSubscription(): bool
    {
        return $this->product_type === self::TYPE_SUBSCRIPTION;
    }

    /**
     * Sanitize WYSIWYG HTML from the game description editor.
     */
    public static function sanitizeDescription(?string $html): ?string
    {
        return HtmlSanitizer::sanitize($html);
    }

    /**
     * Normalize and validate a product_type value.
     */
    public static function normalizeProductType(?string $type): string
    {
        $type = $type ?: self::TYPE_GAME;

        return in_array($type, self::PRODUCT_TYPES, true) ? $type : self::TYPE_GAME;
    }
}
