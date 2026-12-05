<?php

declare(strict_types=1);

namespace App\Services\Sales\Enquiry;

use App\Models\CRM\Enquiry;
use App\Models\User;
use App\Models\Waba\WabaConversation;
use App\Services\OrgService;
use Illuminate\Database\Eloquent\Builder;

/**
 * DEC-317: who may see an enquiry's chats (its WhatsApp conversations and its team chat). An enquiry belongs to the team
 * of its owners — the sales consultant (`x8_sc_code`), the CRE (`assigned_cre_code`) and the CRM (`assigned_crm_code`),
 * stored as emp or person codes. A user sees the chats when an owner is in their team (`OrgService::teamOf()`: the user
 * and everyone below them), so an owner and everyone above an owner do; also the user who created the enquiry,
 * superadmin and `utl.chat.moderate` holders. An enquiry with no owner yet is open to everyone allowed on the screen.
 *
 *   $access = app(EnquiryTeamAccessService::class);
 *   if ($access->canSee(backpack_user(), $enquiry)) { … }
 *   $access->scopeConversations(WabaConversation::query(), backpack_user())->get();
 */
class EnquiryTeamAccessService
{
    /** The enquiry columns that name an owner. */
    public const OWNER_COLUMNS = ['x8_sc_code', 'assigned_cre_code', 'assigned_crm_code'];

    /** Whether the user sees every enquiry's chats: superadmin or a chat moderator. */
    public function seesAll(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('utl.chat.moderate');
    }

    /**
     * The enquiry's owner codes, upper-case.
     *
     * @return list<string>
     */
    public function ownerCodes(Enquiry $enquiry): array
    {
        $codes = [];
        foreach (self::OWNER_COLUMNS as $column) {
            $code = strtoupper(trim((string) $enquiry->getAttribute($column)));
            if ($code !== '') {
                $codes[] = $code;
            }
        }

        return array_values(array_unique($codes));
    }

    /** Whether the user may see the enquiry's WhatsApp and team chat (rules in the class comment). */
    public function canSee(User $user, Enquiry $enquiry): bool
    {
        if ($this->seesAll($user) || (int) $enquiry->getAttribute('created_by') === (int) $user->id) {
            return true;
        }
        $owners = $this->ownerCodes($enquiry);

        return $owners === [] || array_intersect($owners, OrgService::teamOf($user)['codes']) !== [];
    }

    /**
     * Limit a conversation query to what the user may see: conversations of enquiries they may see (within their data
     * scope), of enquiries with no owner, and conversations not linked to an enquiry.
     *
     * @param  Builder<WabaConversation>  $query
     * @return Builder<WabaConversation>
     */
    public function scopeConversations(Builder $query, User $user): Builder
    {
        if ($this->seesAll($user)) {
            return $query;
        }
        $codes = OrgService::teamOf($user)['codes'];
        $visible = Enquiry::query()->where(function (Builder $q) use ($codes, $user) {
            $q->where('created_by', $user->id);
            foreach (self::OWNER_COLUMNS as $column) {
                if ($codes !== []) {
                    $q->orWhereIn($column, $codes);
                }
            }
            $q->orWhere(function (Builder $none) {
                foreach (self::OWNER_COLUMNS as $column) {
                    $none->where(fn (Builder $c) => $c->whereNull($column)->orWhere($column, ''));
                }
            });
        })->selectRaw("CONCAT('XENQ-', id)");

        return $query->where(fn (Builder $q) => $q->whereNull('enquiry_ref')->orWhere('enquiry_ref', '')->orWhereIn('enquiry_ref', $visible));
    }
}
