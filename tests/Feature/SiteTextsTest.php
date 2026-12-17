<?php

namespace Tests\Feature;

use App\Filament\Resources\SiteTextResource;
use App\Filament\Resources\SiteTextResource\Pages\EditSiteText;
use App\Models\SiteText;
use App\Support\SiteTexts;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesStaff;
use Tests\TestCase;

/** « Textes du site » : chaque texte fixe des pages publiques est modifiable (FR et EN) depuis l'administration. */
class SiteTextsTest extends TestCase
{
    use CreatesStaff;
    use RefreshDatabase;

    private const HERO = 'L\'énergie qui fonctionne, de l\'étude à la maintenance.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_the_texts_of_the_public_pages_are_listed_with_their_area(): void
    {
        $r = SiteTexts::sync();

        $this->assertGreaterThan(300, $r['total']);
        $this->assertSame('Accueil', SiteText::query()->where('key', self::HERO)->value('page'));
        $this->assertSame('Pied de page', SiteTexts::pageFor('partials/footer'));
        $this->assertSame(['L\'équipe', 'Bonjour :name'], SiteTexts::keysIn("{{ __('L\\'équipe') }} {{ __(\"Bonjour :name\") }} {{ __(\"x \$y\") }}"));
    }

    public function test_an_edited_text_replaces_the_original_on_the_site_in_each_language(): void
    {
        SiteTexts::sync();
        $this->get('/fr')->assertOk()->assertSee(self::HERO);

        SiteText::query()->where('key', self::HERO)->firstOrFail()->update(['fr' => 'Votre énergie, maîtrisée.', 'en' => 'Your energy, under control.']);

        $this->get('/fr')->assertOk()->assertSee('Votre énergie, maîtrisée.')->assertDontSee(self::HERO);
        $this->get('/en')->assertOk()->assertSee('Your energy, under control.');

        // Champ vidé : retour au texte d'origine.
        SiteText::query()->where('key', self::HERO)->firstOrFail()->update(['fr' => null, 'en' => null]);
        $this->get('/fr')->assertOk()->assertSee(self::HERO);
    }

    public function test_texts_removed_from_the_pages_are_kept_but_marked_unused(): void
    {
        SiteText::query()->create(['key_hash' => sha1('Ancien texte'), 'key' => 'Ancien texte', 'page' => 'Accueil', 'fr' => 'Modifié']);

        SiteTexts::sync();

        $old = SiteText::query()->where('key', 'Ancien texte')->firstOrFail();
        $this->assertFalse($old->in_use);
        $this->assertSame('Modifié', $old->fr);
    }

    public function test_content_editors_can_edit_texts_and_the_variables_must_be_kept(): void
    {
        $text = SiteText::query()->create(['key_hash' => sha1('Bonjour :name'), 'key' => 'Bonjour :name', 'page' => 'Accueil']);
        $editor = $this->staff('editeur_contenu');
        $this->actingAs($editor);

        $this->get(SiteTextResource::getUrl('index'))->assertOk();

        Livewire::test(EditSiteText::class, ['record' => $text->getRouteKey()])
            ->fillForm(['fr' => 'Salut à vous'])
            ->call('save')
            ->assertHasFormErrors(['fr']);

        Livewire::test(EditSiteText::class, ['record' => $text->getRouteKey()])
            ->fillForm(['fr' => 'Salut <b>:name</b>', 'en' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $text->refresh();
        $this->assertSame('Salut :name', $text->fr);   // pas de HTML dans les textes
        $this->assertNull($text->en);
        $this->assertSame($editor->id, $text->updated_by);
        $this->assertSame('Salut :name', SiteTexts::overrides('fr')['Bonjour :name']);
    }

    public function test_staff_without_content_permission_cannot_open_site_texts(): void
    {
        $this->actingAs($this->staff('technicien'));

        $this->get(SiteTextResource::getUrl('index'))->assertForbidden();
        $this->assertFalse(SiteTextResource::canCreate());
    }
}
