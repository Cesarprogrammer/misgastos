<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function accounts() { return $this->hasMany(Account::class); }
    public function accountChecks() { return $this->hasMany(AccountCheck::class); }
    public function categories() { return $this->hasMany(Category::class); }
    public function transactions() { return $this->hasMany(Transaction::class); }
    public function creditCards() { return $this->hasMany(CreditCard::class); }
    public function installmentPlans() { return $this->hasMany(InstallmentPlan::class); }
    public function budgets() { return $this->hasMany(Budget::class); }
    public function savingsGoals() { return $this->hasMany(SavingsGoal::class); }
    public function recurringPayments() { return $this->hasMany(RecurringPayment::class); }
    public function loans() { return $this->hasMany(Loan::class); }
    public function vehicles() { return $this->hasMany(Vehicle::class); }
    public function homes() { return $this->hasMany(Home::class); }
    public function homeProviders() { return $this->hasMany(HomeProvider::class); }
    public function stores() { return $this->hasMany(Store::class); }
    public function products() { return $this->hasMany(Product::class); }
    public function shoppingLists() { return $this->hasMany(ShoppingList::class); }
    public function incomeSources() { return $this->hasMany(IncomeSource::class); }

    public function fortnightItems()
    {
        return $this->hasMany(FortnightItem::class);
    }

    public function fortnightAdjustments()
    {
        return $this->hasMany(FortnightAdjustment::class);
    }
    public function taxDeductions() { return $this->hasMany(TaxDeduction::class); }
    public function annualEvents() { return $this->hasMany(AnnualEvent::class); }
    public function healthPeople() { return $this->hasMany(HealthPerson::class); }
    public function healthPolicies() { return $this->hasMany(HealthPolicy::class); }
    public function healthCheckups() { return $this->hasMany(HealthCheckup::class); }
    public function healthExpenses() { return $this->hasMany(HealthExpense::class); }
    public function retirementProfile() { return $this->hasOne(RetirementProfile::class); }
    public function retirementSnapshots() { return $this->hasMany(RetirementSnapshot::class); }
    public function retirementContributions() { return $this->hasMany(RetirementContribution::class); }

    /** Crea las categorías y una cuenta de efectivo iniciales. */
    public function seedDefaults(): void
    {
        foreach (Category::defaults() as [$name, $type, $class, $color, $icon]) {
            $this->categories()->create(compact('name', 'type', 'color', 'icon') + ['classification' => $class]);
        }
        $this->accounts()->create(['name' => 'Efectivo', 'type' => 'efectivo', 'initial_balance' => 0, 'color' => '#43A047', 'icon' => 'mdi-cash']);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'annual_gross_income',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'annual_gross_income' => 'float',
        ];
    }
}
