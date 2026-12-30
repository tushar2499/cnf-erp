<?php

namespace App\Models\NasFreights;

use App\Enums\NasFreights\CustomerBusinessTypeEnum;
use App\Models\Concerns\HasAuditUsers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class NasFreightsCustomer extends Model
{
    use HasAuditUsers;

    protected $table = 'nas_freights_customers';

    protected $fillable = [
        'branch_id', 'business_type', 'id_prefix', 'customer_group', 'customer_id', 'name', 'mushak_customer_name', 'owner_name',
        'address', 'mushak_address', 'phone', 'fax', 'mobile', 'email', 'sales_person',
        'customer_account', 'vat_id', 'identity_type', 'tin_bin_nid',
        'contact_person_details', 'country', 'division', 'district',
        'city', 'region', 'customer_id_reference', 'postal_code',
        'pay_type', 'portal_password', 'status', 'taxscope',
        'discount', 'commission', 'credit_limit', 'limit_days',
        'security_deposit', 'maturity_days', 'prefix',
    ];

    protected function casts(): array
    {
        return ['business_type' => CustomerBusinessTypeEnum::class];
    }

    /**
     * The customers a business may pick: its own, and the old ones that have no type yet.
     */
    public function scopeForBusiness(Builder $query, CustomerBusinessTypeEnum $type): void
    {
        $query->where(fn (Builder $q) => $q->where('business_type', $type->value)->orWhereNull('business_type'));
    }

    /**
     * The customers that work in a business: its own, and an old one without a type that already has records there.
     * Narrower than forBusiness(), which offers every customer without a type.
     */
    public function scopeWorkingIn(Builder $query, CustomerBusinessTypeEnum $type): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('business_type', $type->value)
            ->orWhere(fn (Builder $untyped) => $untyped
                ->whereNull('business_type')
                ->where(function (Builder $used) use ($type): void {
                    foreach ($this->recordsOfBusiness($type) as $records) {
                        $used->orWhereIn('id', $records->select('customer_id'));
                    }
                })));
    }

    /**
     * The businesses this customer works in, by the same rule as workingIn().
     *
     * @return list<CustomerBusinessTypeEnum>
     */
    public function businessTypes(): array
    {
        return $this->business_type ? [$this->business_type] : $this->businessTypesInUse();
    }

    /**
     * The validation rule for a customer id on a record of one business. Same customers as forBusiness().
     */
    public static function existsForBusiness(CustomerBusinessTypeEnum $type): Exists
    {
        return Rule::exists((new static)->getTable(), 'id')
            ->where(fn ($query) => $query->where(fn ($q) => $q->where('business_type', $type->value)->orWhereNull('business_type')));
    }

    public static function normalizedName(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    /**
     * The customer of the branch that already holds this name, spacing and letter case ignored.
     * With a type it looks in that type, and in the untyped customers unless told not to.
     * Without a type it looks at every customer, because an untyped one is offered everywhere.
     */
    public static function findByName(string $name, ?int $branchId, ?CustomerBusinessTypeEnum $type, bool $withUntyped = true, ?int $exceptId = null): ?self
    {
        $wanted = self::normalizedName($name);

        // Compared here and not in SQL: old names may hold double spaces. A typed holder is named first.
        return static::query()
            ->where('branch_id', $branchId)
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->when($type, fn (Builder $q) => $withUntyped ? $q->forBusiness($type) : $q->where('business_type', $type->value))
            ->orderByDesc('business_type')
            ->get(['id', 'customer_id', 'name', 'business_type'])
            ->first(fn (self $customer) => self::normalizedName($customer->name) === $wanted);
    }

    /**
     * The businesses this customer already has records in.
     *
     * @return list<CustomerBusinessTypeEnum>
     */
    public function businessTypesInUse(): array
    {
        return array_values(array_filter(
            CustomerBusinessTypeEnum::cases(),
            fn (CustomerBusinessTypeEnum $type) => collect($this->recordsOfBusiness($type))
                ->contains(fn (Builder $records) => $records->where('customer_id', $this->id)->exists()),
        ));
    }

    /**
     * @return list<Builder>
     */
    private function recordsOfBusiness(CustomerBusinessTypeEnum $type): array
    {
        return match ($type) {
            CustomerBusinessTypeEnum::TRANSPORT => [NasFreightsBooking::query(), NasFreightsCustomerBill::query()],
            CustomerBusinessTypeEnum::IMPORT    => [NasFreightsFreightBooking::query(), NasFreightsRfq::where('type', $type->value)],
            CustomerBusinessTypeEnum::EXPORT    => [NasFreightsFreightExportBooking::query(), NasFreightsRfq::where('type', $type->value)],
        };
    }

    public static function customerGroups(): array
    {
        return ['CORPORATE_SALES', 'SPECIAL_SALES'];
    }

    public static function generateCustomerId(string $prefix): string
    {
        $last = static::where('id_prefix', $prefix)->lockForUpdate()->max(
            DB::raw('CAST(SUBSTRING(customer_id, '.(strlen($prefix) + 1).') AS UNSIGNED)')
        );

        return $prefix.str_pad(($last ?? 0) + 1, 6, '0', STR_PAD_LEFT);
    }
}
