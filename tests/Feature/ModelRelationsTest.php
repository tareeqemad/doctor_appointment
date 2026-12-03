<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

class ModelRelationsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Runs every relationship of every model against the real schema, so a wrong
     * table, foreign key or pivot column fails here instead of in a screen.
     */
    public function test_every_relationship_matches_the_database(): void
    {
        $checked = 0;

        foreach (Relation::morphMap() as $class) {
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $type = $method->getReturnType();

                if ($method->class !== $class || $method->getNumberOfParameters() > 0
                    || ! $type instanceof ReflectionNamedType || ! is_subclass_of($type->getName(), Relation::class)
                    || $type->getName() === MorphTo::class) {
                    continue;
                }

                try {
                    (new $class)->{$method->name}()->first();   // first(), not exists(): it also selects the pivot columns
                    $checked++;
                } catch (QueryException $exception) {
                    $this->fail("{$class}::{$method->name}() does not match the database: {$exception->getMessage()}");
                }
            }
        }

        $this->assertGreaterThan(100, $checked);
    }

    public function test_every_model_is_in_the_morph_map_and_uses_its_table(): void
    {
        $files = glob(app_path('Models/*.php'));

        $this->assertCount(count($files), Relation::morphMap());

        foreach (Relation::morphMap() as $class) {
            /** @var Model $model */
            $model = new $class;
            $this->assertTrue(
                $this->app['db']->getSchemaBuilder()->hasTable($model->getTable()),
                "{$class} points at a missing table {$model->getTable()}",
            );
        }
    }

    /** Every enum cast in a model is also enforced by the database, with exactly the same values. */
    public function test_every_enum_column_has_a_matching_database_check(): void
    {
        $checked = 0;

        foreach (Relation::morphMap() as $class) {
            /** @var Model $model */
            $model = new $class;

            foreach ($model->getCasts() as $column => $cast) {
                if (! is_string($cast) || ! enum_exists($cast) || ! is_subclass_of($cast, BackedEnum::class)) {
                    continue;
                }

                // kept by a foreign key to the features table instead, which DatabaseDesignRulesTest matches to the enum
                if ("{$model->getTable()}.{$column}" === 'plan_features.feature') {
                    continue;
                }

                $definition = DB::scalar(
                    'SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = ?',
                    ["{$model->getTable()}_{$column}_enum"],
                );
                $this->assertNotNull($definition, "{$model->getTable()}.{$column} has no CHECK for {$cast}");

                preg_match_all("/'([^']+)'/", $definition, $matches);
                $this->assertEqualsCanonicalizing(
                    array_column($cast::cases(), 'value'),
                    $matches[1],
                    "{$model->getTable()}.{$column} CHECK differs from {$cast}",
                );
                $checked++;
            }
        }

        $this->assertGreaterThan(60, $checked);
    }

    public function test_the_appointment_factory_builds_a_valid_booking_with_its_relations(): void
    {
        $appointment = Appointment::factory()->create();

        $appointment->load('patient', 'provider', 'location', 'appointmentType');

        $this->assertSame($appointment->organization_id, $appointment->patient->organization_id);
        $this->assertSame($appointment->organization_id, $appointment->provider->organization_id);
        $this->assertEquals(30, $appointment->starts_at->diffInMinutes($appointment->ends_at));
    }

    public function test_models_record_who_created_and_who_last_changed_a_row(): void
    {
        $creator = User::factory()->create();
        $editor = User::factory()->create();
        $clinic = Organization::factory()->create();
        app(TenantContext::class)->organizationId = $clinic->id;

        $this->actingAs($creator);
        $location = Location::create(['name' => 'Main Street', 'timezone' => 'America/New_York']);

        $this->actingAs($editor);
        $location->update(['name' => 'Main Street Clinic']);
        $location->refresh();

        $this->assertSame($creator->id, $location->created_by_user_id);
        $this->assertSame($editor->id, $location->updated_by_user_id);
        $this->assertTrue($location->load('createdBy', 'updatedBy')->createdBy->is($creator));
    }

    public function test_attaching_a_pivot_row_records_its_clinic_and_author(): void
    {
        $author = User::factory()->create();
        $provider = Provider::factory()->create();
        app(TenantContext::class)->organizationId = $provider->organization_id;
        $location = Location::create(['name' => 'Main Street', 'timezone' => 'America/New_York']);

        $this->actingAs($author);
        $provider->locations()->attach($location);

        $link = DB::table('location_provider')->where('provider_id', $provider->id)->first();
        $this->assertSame($provider->organization_id, $link->organization_id);
        $this->assertSame($author->id, $link->created_by_user_id);
    }

    public function test_tenant_models_only_see_and_create_rows_of_the_current_organization(): void
    {
        $clinic = Organization::factory()->create();
        $otherClinic = Organization::factory()->create();
        Patient::factory()->for($clinic)->create(['last_name' => 'Mine']);
        Patient::factory()->for($otherClinic)->create(['last_name' => 'Theirs']);

        app(TenantContext::class)->organizationId = $clinic->id;
        $location = Location::create(['name' => 'Main Street', 'timezone' => 'America/New_York']);

        $this->assertSame(['Mine'], Patient::pluck('last_name')->all());
        $this->assertSame($clinic->id, $location->organization_id);
        $this->assertNull(Provider::find(Provider::factory()->for($otherClinic)->create()->id));
    }
}
