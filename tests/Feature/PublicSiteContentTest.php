<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Room;
use App\Models\SiteSetting;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSiteContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function admin(): User
    {
        return User::where('email', 'admin@kost.test')->firstOrFail();
    }

    public function test_home_page_renders_testimonials_and_contact_from_the_database(): void
    {
        SiteSetting::put('contact.email', 'halo@baru.test');
        SiteSetting::put('contact.address', 'Jl. Baru No. 1, Jakarta');
        SiteSetting::put('social.instagram', 'https://instagram.com/hunian-baru');

        Testimonial::create([
            'name' => 'Penghuni Basis Data',
            'role' => 'Penghuni unit uji',
            'quote' => 'Testimoni ini berasal dari basis data.',
            'rating' => 4,
            'is_published' => true,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Testimoni ini berasal dari basis data.')
            ->assertSee('Penghuni Basis Data')
            ->assertSee('halo@baru.test')
            ->assertSee('Jl. Baru No. 1, Jakarta')
            ->assertSee('https://instagram.com/hunian-baru');
    }

    public function test_unpublished_testimonials_are_hidden_from_the_public_page(): void
    {
        Testimonial::create([
            'name' => 'Draft Testimoni',
            'quote' => 'Belum boleh tampil.',
            'rating' => 5,
            'is_published' => false,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Belum boleh tampil.')
            ->assertDontSee('Draft Testimoni');
    }

    public function test_room_detail_page_shows_room_information_and_booking_form(): void
    {
        $room = Room::where('status', Room::STATUS_AVAILABLE)->with('property')->firstOrFail();

        $this->get(route('rooms.show', $room))
            ->assertOk()
            ->assertSee('Kamar '.$room->room_number)
            ->assertSee($room->property->name)
            ->assertSee(rupiah($room->price_monthly))
            ->assertSee('Ajukan Booking')
            ->assertSee('name="room_id"', false)
            ->assertSee(route('bookings.store'), false)
            ->assertSee(route('properties.show', $room->property), false);
    }

    public function test_property_detail_page_lists_its_rooms(): void
    {
        $room = Room::with('property')->firstOrFail();

        $this->get(route('properties.show', $room->property))
            ->assertOk()
            ->assertSee($room->property->name)
            ->assertSee($room->property->address)
            ->assertSee('Kamar '.$room->room_number)
            ->assertSee(route('rooms.show', $room), false);
    }

    public function test_published_pages_are_served_and_drafts_return_not_found(): void
    {
        $this->get(route('pages.show', 'kebijakan-privasi'))
            ->assertOk()
            ->assertSee('Kebijakan Privasi');

        $draft = Page::create([
            'slug' => 'halaman-draft',
            'title' => 'Halaman Draft',
            'content' => 'Konten masih draft.',
            'is_published' => false,
        ]);

        $this->get(route('pages.show', $draft))->assertNotFound();
    }

    public function test_admin_can_update_site_settings(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.settings.update'), [
                'settings' => [
                    'contact.email' => 'kontak@example.test',
                    'contact.whatsapp' => '628111222333',
                    'social.tiktok' => 'https://tiktok.com/@hunian',
                ],
            ])
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('site_settings', [
            'key' => 'contact.email',
            'value' => 'kontak@example.test',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('kontak@example.test')
            ->assertSee('https://tiktok.com/@hunian');
    }

    public function test_admin_can_create_and_delete_a_testimonial(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.testimonials.store'), [
                'name' => 'Budi Santoso',
                'role' => 'Penghuni baru',
                'quote' => 'Pelayanan cepat dan ramah.',
                'rating' => 5,
                'sort_order' => 5,
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.testimonials.index'));

        $testimonial = Testimonial::where('name', 'Budi Santoso')->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('admin.testimonials.destroy', $testimonial))
            ->assertRedirect(route('admin.testimonials.index'));

        $this->assertDatabaseMissing('testimonials', ['id' => $testimonial->id]);
    }

    public function test_admin_can_create_update_and_delete_a_page(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.pages.store'), [
                'slug' => 'pusat-bantuan',
                'title' => 'Pusat Bantuan',
                'content' => 'Silakan hubungi pengelola.',
                'sort_order' => 40,
                'is_published' => '1',
                'show_in_footer' => '1',
            ])
            ->assertRedirect(route('admin.pages.index'));

        $page = Page::where('slug', 'pusat-bantuan')->firstOrFail();

        $this->get(route('pages.show', $page))
            ->assertOk()
            ->assertSee('Pusat Bantuan')
            ->assertSee('Silakan hubungi pengelola.');

        $this->actingAs($admin)
            ->put(route('admin.pages.update', $page), [
                'slug' => 'pusat-bantuan',
                'title' => 'Pusat Bantuan Penghuni',
                'content' => 'Konten terbaru.',
                'sort_order' => 40,
                'is_published' => '1',
                'show_in_footer' => '1',
            ])
            ->assertRedirect(route('admin.pages.index'));

        $this->assertSame('Pusat Bantuan Penghuni', $page->fresh()->title);

        $this->actingAs($admin)
            ->delete(route('admin.pages.destroy', $page))
            ->assertRedirect(route('admin.pages.index'));

        $this->assertDatabaseMissing('pages', ['id' => $page->id]);
    }

    public function test_admin_content_management_pages_render(): void
    {
        $admin = $this->admin();
        $testimonial = Testimonial::firstOrFail();
        $page = Page::firstOrFail();

        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertSee('Pengaturan situs');
        $this->actingAs($admin)->get(route('admin.testimonials.index'))->assertOk()->assertSee('Testimoni');
        $this->actingAs($admin)->get(route('admin.testimonials.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.testimonials.edit', $testimonial))->assertOk();
        $this->actingAs($admin)->get(route('admin.pages.index'))->assertOk()->assertSee('Halaman');
        $this->actingAs($admin)->get(route('admin.pages.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.pages.edit', $page))->assertOk();
    }

    public function test_non_admin_cannot_manage_public_site_content(): void
    {
        $tenant = User::where('email', 'penghuni@kost.test')->firstOrFail();

        $this->actingAs($tenant)
            ->get(route('admin.settings.edit'))
            ->assertForbidden();

        $this->actingAs($tenant)
            ->get(route('admin.testimonials.index'))
            ->assertForbidden();

        $this->actingAs($tenant)
            ->get(route('admin.pages.index'))
            ->assertForbidden();
    }
}
