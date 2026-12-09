<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Tests\Support\TwigComponents;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

/** Ui:WebsiteScopeBar names the scope a page edits and carries the form the website selector submits. */
final class WebsiteScopeBarTest extends TestCase
{
    public function testWebsiteScopeNamesTheWebsiteAndWhatItOverrides(): void
    {
        $bar = $this->render(self::scope('website', 'website:shop', 'Example shop'))
            ->filter('[data-scope-bar="website"]');

        self::assertCount(1, $bar);
        self::assertSame('Website', trim($bar->filter('.scope-bar-kind')->text()));
        self::assertSame('Example shop', $bar->filter('strong')->text());
        self::assertStringContainsString('its group, Retail, and All websites', $bar->text());
        self::assertStringContainsString('is-warning', (string) $bar->attr('class'));
    }

    public function testDeploymentScopeSaysAllWebsites(): void
    {
        $bar = $this->render(self::scope('deployment', 'deployment', 'Every website'))
            ->filter('[data-scope-bar="all"]');

        self::assertCount(1, $bar);
        self::assertSame('All websites', $bar->filter('strong')->text());
        self::assertStringContainsString('The default for every website', $bar->text());
    }

    public function testScopeFormSaysWhatThePageShowsAndCanEdit(): void
    {
        $crawler = $this->render(self::scope('group', 'group:retail', 'Retail'));

        $form = $crawler->filter('form[data-scope-form][method="get"][action="/dashboard/collection"][hidden]');
        self::assertCount(1, $form);
        self::assertSame('scope', $form->attr('data-scope-param'));
        self::assertSame('group:retail', $form->attr('data-scope-shows'));
        self::assertSame('all group:retail website:shop', $form->attr('data-scope-accepts'));
        $input = $form->filter('input#website-scope[data-scope-input]');
        self::assertSame('scope', $input->attr('name'));
        self::assertSame('group:retail', $input->attr('value'));
    }

    public function testUnsupportedLineWaitsHiddenForTheSelector(): void
    {
        $bar = $this->render(self::scope('deployment', 'deployment', 'Every website'))->filter('.scope-bar');

        self::assertSame('all', $bar->filter('form[data-scope-form]')->attr('data-scope-shows'));
        $line = $bar->filter('[data-scope-bar-unsupported][hidden]');
        self::assertCount(1, $line);
        self::assertStringContainsString("can't be edited here. You can edit only the scopes you manage.", $line->text());
    }

    public function testScopeErrorIsShownAsAnAlert(): void
    {
        $scope = self::scope('deployment', 'deployment', 'Every website');
        $scope['error'] = 'That website scope is not available. Showing the deployment settings.';

        $alert = $this->render($scope)->filter('[role="alert"]');

        self::assertCount(1, $alert);
        self::assertStringContainsString('not available', $alert->text());
    }

    public function testNoScopeRendersNothing(): void
    {
        self::assertSame('', trim($this->renderHtml(null)));
    }

    /** @return array<string, mixed> */
    private static function scope(string $kind, string $value, string $label): array
    {
        return [
            'kind' => $kind,
            'value' => $value,
            'label' => $label,
            'singular' => 'Group',
            'route' => 'app_collection_settings',
            'error' => null,
            'choices' => [
                ['value' => 'deployment', 'label' => 'Every website', 'group' => 'Deployment'],
                ['value' => 'group:retail', 'label' => 'Retail', 'group' => 'Groups'],
                ['value' => 'website:shop', 'label' => 'Example shop · Retail', 'group' => 'Websites'],
            ],
        ];
    }

    /** @param array<string, mixed>|null $scope */
    private function render(?array $scope): Crawler
    {
        return new Crawler($this->renderHtml($scope));
    }

    /** @param array<string, mixed>|null $scope */
    private function renderHtml(?array $scope): string
    {
        $twig = new Environment(
            new FilesystemLoader(dirname(__DIR__, 2).'/templates'),
            ['strict_variables' => true],
        );
        $twig->addFunction(new TwigFunction(
            'path',
            static fn (string $name): string => $name === 'app_collection_settings' ? '/dashboard/collection' : '/',
        ));
        TwigComponents::register($twig);

        return $twig->createTemplate("{{ component('Ui:WebsiteScopeBar', {scope: scope}) }}")
            ->render(['scope' => $scope]);
    }
}
