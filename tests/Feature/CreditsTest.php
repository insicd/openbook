<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAccounts;
use Tests\TestCase;

class CreditsTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase;

    public function test_guests_can_read_credits_and_notices_without_a_stats_link(): void
    {
        $response = $this->get(route('instance.credits'))->assertOk()
            ->assertSeeInOrder(['GNU AGPL', 'GNU AFFERO GENERAL PUBLIC LICENSE', 'ProseMirror', 'Chart.js Contributors'])
            ->assertSee('Marijn Haverbeke')
            ->assertSee('Vitaly Puzrin')
            ->assertSee('UNICODE LICENSE V3')
            ->assertSee('GeoNames')
            ->assertSee('BSD 3-Clause License')
            ->assertSee('Digital Bazaar')
            ->assertSee('Taylor Otwell')
            ->assertDontSee('href="'.route('stats.index').'"', false);

        $this->assertSame(11, substr_count($response->getContent(), '<details>'));
        $this->assertSame(1, substr_count($response->getContent(), 'href="'.route('instance.credits').'"'));
    }

    public function test_both_footers_link_to_localized_credits_after_the_version(): void
    {
        $user = $this->createFullAccount('alice');
        foreach (['it' => 'Crediti', 'en' => 'Credits', 'fi' => 'Tekijät'] as $locale => $label) {
            $user->settings->update(['locale' => $locale]);
            $response = $this->actingAs($user->fresh())->get(route('instance.credits'))->assertOk()
                ->assertSee('<h1>'.$label.'</h1>', false)
                ->assertSeeInOrder(array_map(
                    fn ($key) => __('openbook.credits.'.$key, [], $locale),
                    ['license', 'intro', 'thanks', 'interface', 'data', 'server']
                ));

            $links = [route('instance.rules'), route('instance.privacy'), route('stats.index'),
                'v'.config('openbook.release_label'), 'href="'.route('instance.credits').'">'.$label.'</a>'];
            $response->assertSeeInOrder([...$links, ...$links], false);
        }
    }
}
