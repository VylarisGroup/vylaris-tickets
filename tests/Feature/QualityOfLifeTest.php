<?php

namespace Tests\Feature;

use App\Mail\PartyHostNotificationMail;
use App\Models\Organizer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QualityOfLifeTest extends TestCase
{
    use RefreshDatabase;

    private Organizer $organizer;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organizer = Organizer::create(['name' => 'Verein A', 'slug' => 'verein-a', 'contact_email' => 'host@example.ch']);
        $this->user = User::factory()->create();
        $this->organizer->users()->attach($this->user, ['role' => 'owner']);
    }

    private function event()
    {
        $event = $this->organizer->events()->create([
            'title' => 'Fest', 'slug' => 'fest', 'type' => 'onsite', 'venue_name' => 'H', 'starts_at' => now()->addDays(3), 'currency' => 'CHF', 'status' => 'published', 'door_sales_enabled' => true,
        ]);
        $event->ticketTypes()->create(['name' => 'Standard', 'price_cents' => 0, 'max_per_order' => 10, 'sort' => 1, 'is_active' => true]);

        return $event;
    }

    public function test_pausing_sales_blocks_online_orders_and_shows_a_notice_but_keeps_door_sales(): void
    {
        $event = $this->event();
        $type = $event->ticketTypes()->firstOrFail();
        $this->get(route('shop.event', [$this->organizer, $event]))->assertOk()->assertSee('Teilen')->assertSee('Tickets');

        $this->actingAs($this->user)->patch(route('organizer.events.pause', [$this->organizer, $event]))->assertSessionHas('status');
        $this->assertTrue($event->fresh()->sales_paused);
        $this->assertFalse($event->fresh()->isOnSale());

        auth()->logout();
        $this->get(route('shop.event', [$this->organizer, $event]))->assertOk()->assertSee('vorübergehend pausiert');
        $this->post(route('shop.order', [$this->organizer, $event]), ['name' => 'Kim', 'email' => 'k@example.ch', 'method' => 'free', 'items' => [$type->id => 1]])
            ->assertSessionHasErrors('checkout');
        $this->assertSame(0, $event->orders()->count());
        $this->assertTrue($event->fresh()->door_sales_enabled); // Abendkasse bleibt unberührt

        $this->actingAs($this->user)->get(route('organizer.events.show', [$this->organizer, $event]))->assertSee('Verkauf fortsetzen')->assertSee('pausiert');
        $this->actingAs($this->user)->patch(route('organizer.events.pause', [$this->organizer, $event]));
        $this->assertTrue($event->fresh()->isOnSale());

        // Kopie startet nicht pausiert.
        $this->actingAs($this->user)->patch(route('organizer.events.pause', [$this->organizer, $event]));
        $this->actingAs($this->user)->post(route('organizer.events.duplicate', [$this->organizer, $event]));
        $this->assertFalse($this->organizer->events()->where('slug', '!=', 'fest')->firstOrFail()->sales_paused);
    }

    public function test_party_duplicate_copies_settings_cover_and_items_but_no_guests(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('party-covers/a.jpg', 'x');
        $party = $this->organizer->parties()->create(['title' => 'Fest', 'starts_at' => now()->addDays(9), 'theme' => 'berry', 'font' => 'serif', 'cover_path' => 'party-covers/a.jpg', 'allow_items' => true,
            'questions' => [['id' => 'qabc', 'label' => 'Essen', 'options' => []]]]);
        $party->items()->create(['label' => 'Salat']);
        $party->items()->create(['label' => 'Gast-Kuchen', 'added_by_guest' => true]);
        $party->guests()->create(['name' => 'Anna']);

        $this->actingAs($this->user)->post(route('organizer.parties.duplicate', [$this->organizer, $party]))->assertRedirect();
        $copy = $this->organizer->parties()->where('id', '!=', $party->id)->firstOrFail();
        $this->assertSame('Fest (Kopie)', $copy->title);
        $this->assertSame('berry', $copy->theme);
        $this->assertSame('Essen', $copy->questions[0]['label']);
        $this->assertNotSame($party->cover_path, $copy->cover_path);
        Storage::disk('public')->assertExists($copy->cover_path);
        $this->assertSame(['Salat'], $copy->items()->pluck('label')->all());
        $this->assertSame(0, $copy->guests()->count());
        $this->assertSame(1, $party->guests()->count());
    }

    public function test_host_is_notified_about_new_or_changed_answers_only(): void
    {
        Mail::fake();
        $party = $this->organizer->parties()->create(['title' => 'Fest', 'starts_at' => now()->addDays(9), 'allow_companions' => true, 'max_companions' => 2]);
        $g = $party->guests()->create(['name' => 'Anna']);

        $this->post(route('party.rsvp', $g->token), ['response' => 'yes'])->assertSessionHasNoErrors();
        Mail::assertSent(PartyHostNotificationMail::class, fn ($m) => $m->hasTo('host@example.ch') && $m->previous === null);
        $this->post(route('party.rsvp', $g->token), ['response' => 'yes', 'message' => 'Nur eine Notiz']);
        Mail::assertSent(PartyHostNotificationMail::class, 1);
        $this->post(route('party.rsvp', $g->token), ['response' => 'no']);
        Mail::assertSent(PartyHostNotificationMail::class, 2);
        Mail::assertSent(PartyHostNotificationMail::class, fn ($m) => $m->previous === 'yes' && $m->guest->response === 'no');

        $party->update(['notify_host' => false]);
        $this->post(route('party.rsvp', $g->token), ['response' => 'maybe']);
        Mail::assertSent(PartyHostNotificationMail::class, 2);
    }

    public function test_guest_list_shows_search_and_filters_for_longer_lists(): void
    {
        $party = $this->organizer->parties()->create(['title' => 'Fest', 'starts_at' => now()->addDays(9)]);
        foreach (range(1, 6) as $i) {
            $party->guests()->create(['name' => "Gast $i"]);
        }
        $this->actingAs($this->user)->get(route('organizer.parties.show', [$this->organizer, $party]))->assertOk()->assertSee('Name oder E-Mail suchen')->assertSee('Vielleicht');
    }
}
