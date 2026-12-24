<?php

namespace DiscordPings\Tests\Unit;

use DiscordPings\Models\TacticalEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\TestCase;

/** Who FC Opportunities, Form-up, Schedule and the trace show an op to. */
class VisibleToViewerTest extends TestCase
{
    private const OWN = 98000001;
    private const OTHER = 98000002;
    private const TEST_FIRST = 2100000000;
    private const TEST_LAST = 2100000099;

    protected function setUp(): void
    {
        DB::$broken = [];
        DB::$tables = ['refresh_tokens' => [(object) [
            'refresh_tokens.user_id' => 5,
            'character_affiliations.corporation_id' => self::OWN,
        ]]];
    }

    protected function tearDown(): void
    {
        DB::$broken = [];
        DB::$tables = [];
    }

    private function viewer(bool $superuser = false, array $permissions = [], array $roles = []): object
    {
        return new class($superuser, $permissions, $roles) {
            public int $id = 5;
            public object $roles;

            public function __construct(private bool $superuser, private array $permissions, array $roles)
            {
                $this->roles = new class($roles) {
                    public function __construct(private array $ids)
                    {
                    }

                    public function pluck(string $column): Collection
                    {
                        return new Collection($this->ids);
                    }
                };
            }

            public function isAdmin(): bool
            {
                return $this->superuser;
            }

            public function can(string $permission): bool
            {
                return $this->superuser || in_array($permission, $this->permissions, true);
            }
        };
    }

    private function shows(?object $viewer, ?int $corporation, ?int $role = null): bool
    {
        $query = new RowQuery(['corporation_id' => $corporation, 'role_id' => $role]);
        (new TacticalEvent())->scopeVisibleTo($query, $viewer);

        return $query->passes();
    }

    public function test_a_plugin_admin_sees_their_own_corporation_and_not_another(): void
    {
        $admin = $this->viewer(permissions: ['discordpings.admin']);

        $this->assertTrue($this->shows($admin, self::OWN));
        $this->assertTrue($this->shows($admin, null));
        $this->assertFalse($this->shows($admin, self::OTHER));
    }

    public function test_a_plugin_admin_is_held_to_the_role_on_a_real_op(): void
    {
        $this->assertFalse($this->shows($this->viewer(permissions: ['discordpings.admin']), self::OWN, 7));
        $this->assertTrue($this->shows($this->viewer(permissions: ['discordpings.admin'], roles: [7]), self::OWN, 7));
    }

    public function test_a_plugin_admin_sees_the_test_corporations_and_nothing_beside_them(): void
    {
        $admin = $this->viewer(permissions: ['discordpings.admin']);

        $this->assertTrue($this->shows($admin, self::TEST_FIRST));
        $this->assertTrue($this->shows($admin, self::TEST_LAST));
        $this->assertFalse($this->shows($admin, self::TEST_FIRST - 1));
        $this->assertFalse($this->shows($admin, self::TEST_LAST + 1));
    }

    public function test_an_fc_sees_neither_another_corporation_nor_the_test_ones(): void
    {
        $fc = $this->viewer(permissions: ['discordpings.send']);

        $this->assertTrue($this->shows($fc, self::OWN));
        $this->assertFalse($this->shows($fc, self::OTHER));
        $this->assertFalse($this->shows($fc, self::TEST_FIRST));
    }

    public function test_a_superuser_sees_every_row(): void
    {
        $this->assertTrue($this->shows($this->viewer(superuser: true), self::OTHER, 7));
    }

    public function test_nobody_signed_in_sees_only_what_is_open_to_all(): void
    {
        $this->assertTrue($this->shows(null, null));
        $this->assertFalse($this->shows(null, self::OWN));
        $this->assertFalse($this->shows(null, self::TEST_FIRST));
    }

    public function test_a_failed_corporation_read_hides_rows_rather_than_showing_them(): void
    {
        DB::$broken['refresh_tokens'] = new \RuntimeException('gone');

        $this->assertFalse($this->shows($this->viewer(permissions: ['discordpings.admin']), self::OWN));
    }
}

/** Answers for one row what the database would, nested groups and OR included. */
class RowQuery
{
    private ?bool $result = null;

    public function __construct(private array $row)
    {
    }

    public function passes(): bool
    {
        return $this->result ?? true;
    }

    public function where(callable $group): self
    {
        $nested = new self($this->row);
        $group($nested);

        return $this->both($nested->passes());
    }

    public function whereNull(string $column): self
    {
        return $this->both($this->row[$column] === null);
    }

    public function orWhereIn(string $column, array $values): self
    {
        return $this->either(in_array($this->row[$column], $values, true));
    }

    public function orWhereBetween(string $column, array $range): self
    {
        $value = $this->row[$column];

        return $this->either($value !== null && $value >= $range[0] && $value <= $range[1]);
    }

    private function both(bool $answer): self
    {
        $this->result = $this->passes() && $answer;

        return $this;
    }

    private function either(bool $answer): self
    {
        $this->result = $this->result === null ? $answer : $this->result || $answer;

        return $this;
    }
}
