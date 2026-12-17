# Laravel

For Laravel 11 and later. The service provider is auto-discovered.

## Setup

```bash
composer require caelrik/ui
php artisan vendor:publish --tag=caelrik-assets     # public/vendor/caelrik
php artisan vendor:publish --tag=caelrik-elfinder   # only for the File Manager
php artisan caelrik:check                           # checks the setup
```

After each update, publish the assets again with `--force`: without it, Laravel keeps the files already there. `caelrik:check` says when they are not those of the installed version (see [Check the setup](./getting-started#check-the-setup)).

## Blade

```blade
<x-caelrik-assets />
<x-caelrik-assets custom-theme="{{ asset('css/acme.css') }}" :nonce="$cspNonce" />

<x-caelrik :component="$grid" />
```

`<x-caelrik-assets>` takes `base-url` (default `asset('vendor/caelrik')`), `nonce`, `theme` and `custom-theme`.

`<x-caelrik-admin-layout :layout="$layout">` writes an [admin layout](../components/admin-layout#in-a-template) around what it holds, so a Blade layout can wrap every page in it:

```blade
<x-caelrik-admin-layout :layout="$layout">
    @yield('content')
</x-caelrik-admin-layout>
```

## A server-side grid with Eloquent

```php
use App\Models\User;
use Caelrik\Ui\Adapters\Laravel\EloquentDataSource;
use Caelrik\Ui\Components\Grid;
use Illuminate\Http\Request;

final class UserController extends Controller
{
    private function grid(): Grid
    {
        return Grid::make('users')
            ->caption('Users')
            ->url(route('users.data'))
            ->column('name')
            ->column('email', 'E-mail')
            ->export('copy', 'csv');
    }

    public function index()
    {
        return view('users.index', ['grid' => $this->grid()]);
    }

    public function data(Request $request)
    {
        $source = new EloquentDataSource(User::query(), ['name', 'email']);

        return response()->json($this->grid()->respond($source, $request->query()));
    }
}
```

## Forms

```php
$form = Form::make('contact')
    ->action(route('contact.store'))
    ->csrf(csrf_token())
    ->add(Field::email('email')->required())
    ->errors(session('errors')?->getBag('default')->toArray() ?? [])
    ->values(old());
```

`errors()` accepts Laravel's message bag arrays (`field => [messages]`) and dotted names such as `address.city`.

## CSRF for JSON requests

Components that post JSON (Scheduler, uploads, File Manager, ThemeBuilder) send the token in the `X-CSRF-TOKEN` header, which Laravel's middleware checks: pass `csrf_token()` to their `csrf()` method.

## The example

`examples/laravel/` holds drop-in controllers, routes and views, checked on Laravel 13. See its README.
