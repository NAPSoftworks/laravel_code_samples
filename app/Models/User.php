<?php

namespace App\Models;

use App\Constants\UserNotification;
use App\Constants\UserRole as UserRoleConst;
use App\Models\CompanyRole;
use App\Models\Course;
use App\Models\CourseStep;
use App\Models\UserCertificate;
use App\Models\UserRole;
use App\Models\Category;
use App\Models\LeaderboardTeam;
use App\Models\SuccessStoryUserReaction;
use App\Services\FileUpload\UploadManager;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Contracts\JWTSubject;

/**
 * @property-read int $id
 * @property string $username
 * @property string $title
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string $role
 * @property string $password
 * @property string $remember_token
 * @property string $sync_with_api
 * @property string $avatar_path
 * @property string $field_force
 * @property string $region
 * @property string $area
 * @property string $territory
 * @property string $country
 * @property int $notifications_enabled
 * @property bool $is_blocked
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property \Illuminate\Support\Carbon $deleted_at
 *
 * -----
 *
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Client[] $clients
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\ClientModule[] $clientModules
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Category[] $categoryRestrictions
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\LeaderboardTeam[] $leaderboardTeams
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserRole[] $roles
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\CompanyRole[] $companyRoles
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Course[] $completedCourses
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\CourseStep[] $completedCourseSteps
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserCertificate[] $certificatesAsLearner
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserSeenResource[] $resourcesSeen
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserFavoritedResource[] $resourcesFavorited
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserRewardedResource[] $resourcesRewarded
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserAssessmentSession[] $assessmentSessions
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\UserUpload[] $uploads
 */
class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * @var string
     */
    public const FILES_AVATAR = 'avatar_path';

    /**
     * @var string
     */
    public const FILES = [
        self::FILES_AVATAR,
    ];

    /**
     * @var array
     */
    protected $fillable = [
        'username',
        'title',
        'first_name',
        'last_name',
        'email',
        'password',
        'sync_with_api',
        'field_force',
        'region',
        'area',
        'territory',
        'country',
        'notifications_enabled',
        'is_blocked',
    ];

    /**
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @var array
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_blocked' => 'bool',
    ];

    /**
     * @return bool
     */
    public function isAnyAdmin(): bool
    {
        return in_array($this->role, [UserRoleConst::MANAGER, UserRoleConst::ADMIN]);
    }

    /**
     * @return bool
     */
    public function isAdmin(): bool
    {
        return $this->role === UserRoleConst::ADMIN;
    }

    /**
     * @return string
     */
    public function greetingName(): string
    {
        if ($this->first_name && $this->last_name) {
            return "{$this->first_name} {$this->last_name}";
        }

        if ($this->username) {
            return $this->username;
        }

        return Str::before($this->email, '@');
    }

    /**
     * Return `true` if the user wants to receive the provided notification.
     *
     * @param int $notification
     * @return bool
     */
    public function wantsNotification(int $notification): bool
    {
        return UserNotification::hasBit($this->notifications_enabled, $notification);
    }

    /**
     * Get the identifier that will be stored in the subject claim of the JWT.
     *
     * @return mixed
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Return a key value array containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        return [
            'role' => $this->role,
        ];
    }

    /**
     * Return the url to `avatar_path`.
     *
     * @return string|null
     */
    public function avatarUrl(): ?string
    {
        if (!$this->avatar_path) {
            return null;
        }

        return UploadManager::temporaryUrl($this->avatar_path);
    }

    /**
     * Return clients managed by the user.
     *
     * @return Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function clients(): BelongsToMany
    {
        return $this->belongsToMany(Client::class, 'user_client_accesses');
    }

    /**
     * Return client modules to which the user has access.
     *
     * @return Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function clientModules(): BelongsToMany
    {
        return $this->belongsToMany(ClientModule::class, 'user_client_module_accesses');
    }

    /**
     * Return categories to which the user has restricted access.
     *
     * @return Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function categoryRestrictions(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'user_category_restrictions', 'user_id', 'category_id');
    }

    /**
     * @return Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function leaderboardTeams(): BelongsToMany
    {
        return $this->belongsToMany(LeaderboardTeam::class, 'leaderboard_teams_users', 'user_id', 'leaderboard_team_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function roles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    /**
     * @return Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function companyRoles(): BelongsToMany
    {
        return $this->belongsToMany(CompanyRole::class, 'user_company_role', 'user_id', 'company_role_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function certificatesAsLearner(): HasMany
    {
        return $this->hasMany(UserCertificate::class, 'learner_user_id');
    }

    /**
     * @return Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function completedCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'user_course_completed', 'user_id', 'course_id');
    }

    /**
     * @return Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function completedCourseSteps(): BelongsToMany
    {
        return $this->belongsToMany(CourseStep::class, 'user_course_step_completed', 'user_id', 'course_step_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function resourcesSeen(): HasMany
    {
        return $this->hasMany(UserSeenResource::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function resourcesFavorited(): HasMany
    {
        return $this->hasMany(UserFavoritedResource::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function resourcesRewarded(): HasMany
    {
        return $this->hasMany(UserRewardedResource::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function assessmentSessions(): HasMany
    {
        return $this->hasMany(UserAssessmentSession::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function scormSessions(): HasMany
    {
        return $this->hasMany(UserScormSession::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function uploads(): HasMany
    {
        return $this->hasMany(UserUpload::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function userReactions(): HasMany
    {
        return $this->hasMany(SuccessStoryUserReaction::class);
    }
}
