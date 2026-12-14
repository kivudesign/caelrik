# Why Caelrik

Caelrik UI gives PHP developers the components that commercial suites sell (grids, charts, schedulers, Gantt charts, forms, file managers) for free and as open source. They are accessible and secure by default, and you write them in the language your application already uses.

## Who it is for

- **PHP applications rendered on the server**, with Laravel, Symfony or no framework, that need rich screens without becoming a JavaScript project.
- **Dashboards, admin panels and business applications**: tables with filters, actions and exports, forms with validation, calendars, plans, files, key figures.
- **Teams that would otherwise buy a commercial suite**, or put together jQuery plugins that each look and behave differently.

## The aim

Caelrik aims at the breadth of [Telerik UI](https://www.telerik.com/)'s catalogue, with the depth of [Filament](https://filamentphp.com) on admin and business screens. It is under the MIT license, with no paid edition: every component is in the package, and the work goes into the components and how they are used.

It builds on proven open-source libraries (DataTables, Apache ECharts, FullCalendar, Quill, FilePond, Parsley.js, elFinder…) under the MIT, Apache 2.0 or BSD license, and on Bootstrap 5.3 for its look.

## Why PHP components, and not React, Vue or Angular

A React, Vue or Angular component library fits an application whose interface is a JavaScript single-page app. Most PHP applications are not built that way: the server renders the page. For them, Caelrik keeps the interface where the application is.

- **One definition, in PHP.** The `Grid` that renders the table also answers its data requests:

  ```php
  $grid = Grid::make('users')->url('/users/data')->column('name')->column('email');

  // In the /users/data route:
  return $grid->respond($source, $request->query());
  ```

  Nothing is described twice, once in PHP for the API and once in JavaScript for the screen.
- **No build step.** `composer require caelrik/ui` installs the components and their built bundle; Node.js is not needed. The assets can come from a CDN, or from npm in a project that has a bundler.
- **HTML first.** Every component renders real HTML that works before the JavaScript runs, or without it: a grid is a table, a chart has a data table, an accordion shows its panels, a form posts as a page. The [script enhances it](./how-it-works).
- **Any PHP application.** Plain PHP, Blade or Twig: Laravel and Symfony have adapters, and neither is required.
- **Only what the page uses.** Each library and its stylesheet load on the pages that have its component.

If your interface is already a JavaScript single-page app, a component library for its framework suits it better.

## Principles

- **Accessible**: WCAG 2.2 AA, following the WAI-ARIA patterns, with the keyboard and screen readers.
- **Secure**: text is escaped unless you pass HTML you trust; requests carry CSRF tokens; no inline script or style, so a strict [Content Security Policy](./csp) works.
- **Yours to adapt**: every text can be translated with `labels()`, and the look follows Bootstrap's variables and the [Theme builder](../components/theme-builder).

## The name

> **cael** *(Caelrik's own word)*: a sky of components. Separate pieces, each one complete like a star, that together form one figure over your application.

*Cael* comes from the Latin *caelum*: the sky, the heavens, the root of *celestial*. The meaning is ours: a constellation is a group of stars read as one shape, and Caelrik is a group of components used as one.

- **Each component stands alone**: a grid, a chart or a form works on its own page, and loads only what it needs.
- **Together they make one figure**: the same look, the same way of writing them in PHP, the same rules for accessibility and security.

The logo draws it: stars that form a C.
