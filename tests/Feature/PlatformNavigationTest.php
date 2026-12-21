<?php

use App\Models\DocumentPrintingConfig;
use App\Models\PrintShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $this->shop = PrintShop::create([
        'user_id' => $this->owner->id,
        'name' => 'Campus Print Studio',
        'is_setup_completed' => true,
        'approval_status' => 'approved',
    ]);
    $this->shop->services()->createMany([
        ['service_key' => 'thesis_binding', 'is_active' => true],
        ['service_key' => 'document_printing', 'is_active' => true],
    ]);
});

test('the storefront shows only the selected shops document price', function () {
    DocumentPrintingConfig::create(['print_shop_id' => $this->shop->id, 'page_price_bw_a4' => 3.75]);
    $otherOwner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $other = PrintShop::create(['user_id' => $otherOwner->id, 'name' => 'Another Shop']);
    DocumentPrintingConfig::create(['print_shop_id' => $other->id, 'page_price_bw_a4' => 99.99]);

    $this->get(route('shops.show', $this->shop))
        ->assertOk()
        ->assertSee('₱3.75')
        ->assertDontSee('₱99.99')
        ->assertSee(route('customer.shop.order-document', $this->shop), false);
});

test('a storefront pause survives polling and restores ordering when it expires', function () {
    $service = $this->shop->services()->where('service_key', 'document_printing')->firstOrFail();
    $service->update(['pause_reason' => 'Printer maintenance', 'paused_until' => now()->addHour()]);

    $component = Livewire::test('pages::shop', ['shop' => $this->shop->id])
        ->assertSee('Printer maintenance')
        ->assertDontSeeHtml(route('customer.shop.order-document', $this->shop));

    $this->travel(2)->hours();

    $component->call('$refresh')
        ->assertDontSee('Printer maintenance')
        ->assertSeeHtml(route('customer.shop.order-document', $this->shop));
});

test('directory service filters keep customers with shops offering that service', function () {
    $this->shop->services()->where('service_key', 'document_printing')->update(['is_active' => false]);

    $this->get(route('shops.index', ['service' => 'document_printing']))
        ->assertOk()->assertDontSee('Campus Print Studio');
    $this->get(route('shops.index', ['service' => 'thesis_binding']))
        ->assertOk()->assertSee('Campus Print Studio');
});

test('owner settings offer shop controls without guest registration links', function () {
    $this->actingAs($this->owner)->get(route('owner.platform'))
        ->assertOk()
        ->assertSee(route('owner.platform.save'), false)
        ->assertSee(route('owner.staff.invite'), false)
        ->assertSee(route('shops.show', $this->shop), false)
        ->assertDontSee(route('owner.register'), false);

    $this->shop->update(['approval_status' => 'rejected', 'rejection_reason' => 'Please complete the address.']);
    $this->actingAs($this->owner->fresh());

    $this->get(route('owner.platform'))
        ->assertSee('Please complete the address.')
        ->assertDontSee(route('shops.show', $this->shop), false);
});

test('application review filters by status and excludes actions for incomplete setup', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $this->shop->update(['approval_status' => 'pending', 'is_setup_completed' => false]);

    $this->actingAs($admin)->get(route('admin.shops'))
        ->assertOk()->assertSee('Campus Print Studio')
        ->assertDontSee(route('admin.shops.review', $this->shop), false);

    $this->get(route('admin.shops', ['status' => 'approved']))
        ->assertOk()->assertDontSee('Campus Print Studio');

    $this->shop->update(['is_setup_completed' => true]);
    $this->get(route('admin.shops'))->assertSee(route('admin.shops.review', $this->shop), false);
});

test('customer service discovery sends customers to shop selection without fixed prices', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_CUSTOMER]))->get(route('customer.dashboard'))
        ->assertOk()
        ->assertSee(route('shops.index'), false)
        ->assertSee(route('customer.order-thesis'), false)
        ->assertSee(route('customer.order-document'), false)
        ->assertDontSee('₱350.00')
        ->assertDontSee('₱1.50');
});

test('owner and invitation forms retain their submission destinations in the auth layout', function () {
    $this->get(route('owner.register'))
        ->assertOk()
        ->assertSee(route('owner.register.store'), false)
        ->assertSee('data-test="theme-toggle"', false);

    $this->get(route('staff.invitation', 'example-token'))
        ->assertOk()
        ->assertSee(route('staff.invitation.accept', 'example-token'), false)
        ->assertSee('data-test="theme-toggle"', false);
});

test('landing page describes available services with a navigable heading structure', function () {
    $response = $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('shops.index'), false)
        ->assertSee(route('owner.register'), false)
        ->assertSee('Your printing projects,')
        ->assertSee('Example order')
        ->assertSee('Complete setup and submit your shop for approval')
        ->assertSee(route('shops.index', ['service' => 'document_printing']), false)
        ->assertSee(route('shops.index', ['service' => 'thesis_binding']), false)
        ->assertDontSee('ID services')
        ->assertDontSee('dispatch customer notifications automatically');

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);

    expect($xpath->evaluate('count(//main//h1)'))->toBe(1.0)
        ->and($xpath->evaluate('count(//main//h2)'))->toBe(6.0)
        ->and($xpath->evaluate('count(//main/section[@aria-labelledby])'))->toBe(6.0)
        ->and($xpath->evaluate('count(//section[@id="services"] | //section[@id="how-it-works"] | //section[@id="for-shop-owners"] | //section[@id="reviews"] | //section[@id="pricing"])'))->toBe(5.0)
        ->and($xpath->evaluate('count(//main//ol[@aria-label="Ordering steps"]/li)'))->toBe(3.0);
});

test('landing page labels sample orders ratings and free capstone pricing honestly', function () {
    $response = $this->get(route('home'))
        ->assertOk()
        ->assertSee('ORD-2026-0148')
        ->assertSee('₱860.00')
        ->assertSee('Payment verified')
        ->assertSee('In production')
        ->assertDontSee('Demo data')
        ->assertSee('Hardbound manuscript')
        ->assertSee('Royal blue · Gold foil')
        ->assertSee('₱360.00')
        ->assertSee('₱500.00')
        ->assertSee('Tarpaulin, PVC IDs, T-shirts, and more.')
        ->assertSee('<s>₱3,999</s>', false)
        ->assertSee('not collected testimonials')
        ->assertSee('₱0')
        ->assertSee('<s>₱499</s>', false)
        ->assertSee('<s>₱4,999</s>', false)
        ->assertSee('No payment collected during the preview.')
        ->assertSee('Printing and binding orders are charged separately');

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);

    expect($xpath->evaluate('count(//section[@id="reviews"]//figure)'))->toBe(3.0)
        ->and($xpath->evaluate('count(//section[@id="pricing"]//article)'))->toBe(3.0)
        ->and($xpath->evaluate('count(//section[@id="pricing"]//a[@href="'.route('owner.register').'"])'))->toBe(3.0);
});

test('signed in visitors can return to their dashboard from the landing page', function () {
    $this->actingAs(User::factory()->create(['role' => User::ROLE_CUSTOMER]))
        ->get(route('home'))
        ->assertOk()
        ->assertSee('Open my dashboard')
        ->assertSee(route('dashboard'), false)
        ->assertDontSee('Register your print shop');
});

test('service configuration pages lead back to shop management', function () {
    $this->actingAs($this->owner)->get(route('owner.document-printing'))
        ->assertOk()->assertSee(route('owner.platform').'#availability', false);
    $this->get(route('owner.thesis-binding'))
        ->assertOk()->assertSee(route('owner.platform').'#availability', false);
});

test('invalid availability changes preserve input only for the submitted service', function () {
    $service = $this->shop->services()->where('service_key', 'document_printing')->firstOrFail();

    $response = $this->actingAs($this->owner)->from(route('owner.platform'))->followingRedirects()->post(route('owner.availability', $service), [
        'availability_service' => $service->id,
        'capacity' => 37,
        'pause_reason' => 'Replace damaged printer rollers',
        'paused_until' => now()->subHour()->format('Y-m-d\TH:i'),
    ])->assertOk()
        ->assertSee('The paused until field must be a date after now.')
        ->assertSee('value="37"', false)
        ->assertSee('Replace damaged printer rollers');

    expect(substr_count($response->getContent(), 'Replace damaged printer rollers'))->toBe(1);
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->evaluate('count(//form[@action="'.route('owner.availability', $service).'"]//details[@open])'))->toBe(1.0);
});
test('public navigation uses direct links between the landing page and shop directory', function () {
    foreach (['home', 'shops.index'] as $routeName) {
        $response = $this->get(route($routeName))->assertOk();
        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);

        expect($xpath->evaluate('count(//header//a[@*[name()="wire:navigate"]])'))->toBe(0.0)
            ->and($xpath->evaluate('count(//header//a[@href="'.route('home').'"])'))->toBe(1.0)
            ->and($xpath->evaluate('count(//header//a[@href="'.route('shops.index').'"])'))->toBe(1.0);
    }
});

test('registration screens share a bidirectional customer and shop owner switcher', function () {
    foreach (['register', 'owner.register'] as $routeName) {
        $response = $this->get(route($routeName))
            ->assertOk()
            ->assertSee(route('register'), false)
            ->assertSee(route('owner.register'), false)
            ->assertSee(route('login'), false)
            ->assertSee('data-test="theme-toggle"', false)
            ->assertDontSee('Dev quick login');

        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);

        expect($xpath->evaluate('count(//a[@*[name()="wire:navigate"]])'))->toBe(0.0);
    }

    $this->get(route('register'))
        ->assertOk()
        ->assertDontSee('Production staff join through an invitation from their shop owner.');

    $this->get(route('owner.register'))
        ->assertOk()
        ->assertSee('Production staff join through an invitation from their shop owner.');
});

test('auth header links directly to home and shop directory while guest header labels shop registration', function () {
    $loginResponse = $this->get(route('login'))->assertOk();
    $loginDocument = new DOMDocument;
    @$loginDocument->loadHTML($loginResponse->getContent());
    $loginXpath = new DOMXPath($loginDocument);

    expect($loginXpath->evaluate('count(//header//a[@*[name()="wire:navigate"]])'))->toBe(0.0)
        ->and($loginXpath->evaluate('count(//header//a[@href="'.route('home').'"])'))->toBe(1.0)
        ->and($loginXpath->evaluate('count(//header//a[@href="'.route('shops.index').'"])'))->toBe(1.0);

    $homeResponse = $this->get(route('home'))->assertOk();
    $homeDocument = new DOMDocument;
    @$homeDocument->loadHTML($homeResponse->getContent());
    $homeXpath = new DOMXPath($homeDocument);

    expect(trim($homeXpath->evaluate('string(//header//a[@href="'.route('owner.register').'"])')))->toBe('Register a shop');
});

test('public and auth pages share the exact dynamic home navbar without duplicated headers', function () {
    $routes = [
        'home' => '#pricing',
        'shops.index' => route('home').'#pricing',
        'login' => route('home').'#pricing',
        'register' => route('home').'#pricing',
        'owner.register' => route('home').'#pricing',
    ];

    foreach ($routes as $routeName => $expectedPlansHref) {
        $response = $this->get(route($routeName))
            ->assertOk()
            ->assertSee('Find a shop. Make it print.')
            ->assertDontSee('Print shop platform')
            ->assertDontSee('Browse shops');

        $document = new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);

        expect($xpath->evaluate('count(//header)'))->toBe(1.0)
            ->and($xpath->evaluate('count(//header//a[@href="'.route('home').'"])'))->toBe(1.0)
            ->and(trim($xpath->evaluate('string(//header//a[@href="'.route('shops.index').'"])')))->toBe('Find shops')
            ->and(trim($xpath->evaluate('string(//header//a[@href="'.$expectedPlansHref.'"])')))->toBe('Shop plans')
            ->and(trim($xpath->evaluate('string(//header//a[@href="'.route('owner.register').'"])')))->toBe('Register a shop')
            ->and(trim($xpath->evaluate('string(//header//a[@href="'.route('login').'"])')))->toBe('Sign in');
    }

    $shopsDom = new DOMDocument;
    @$shopsDom->loadHTML($this->get(route('shops.index'))->getContent());
    $shopsXpath = new DOMXPath($shopsDom);
    expect($shopsXpath->evaluate('string(//header//a[@href="'.route('shops.index').'"]/@aria-current)'))->toBe('page');

    $ownerRegDom = new DOMDocument;
    @$ownerRegDom->loadHTML($this->get(route('owner.register'))->getContent());
    $ownerRegXpath = new DOMXPath($ownerRegDom);
    expect($ownerRegXpath->evaluate('string(//header//a[@href="'.route('owner.register').'"]/@aria-current)'))->toBe('page');

    $loginDom = new DOMDocument;
    @$loginDom->loadHTML($this->get(route('login'))->getContent());
    $loginXpath = new DOMXPath($loginDom);
    expect($loginXpath->evaluate('string(//header//a[@href="'.route('login').'"]/@aria-current)'))->toBe('page');
});
