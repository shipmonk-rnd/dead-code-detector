<?php declare(strict_types = 1);

namespace LatteProvider;

use Latte\Attributes\TemplateFilter;
use Latte\Attributes\TemplateFunction;
use Latte\Engine;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

class EngineParametersParent
{
    public EngineInheritedChild $inherited;

    public function parentNotUsed(): void // error: Unused LatteProvider\EngineParametersParent::parentNotUsed
    {
    }
}

class EngineParameters extends EngineParametersParent
{
    public string $title = '';

    public EngineChild $child;

    public function getTitle(): string // error: Unused LatteProvider\EngineParameters::getTitle
    {
        return $this->title;
    }

    #[TemplateFilter]
    public function upper(string $s): string
    {
        return $s;
    }

    #[TemplateFunction]
    public function now(): int
    {
        return 0;
    }

    public static function staticNotUsed(): void // error: Unused LatteProvider\EngineParameters::staticNotUsed
    {
    }

    private function privateNotUsed(): void // error: Unused LatteProvider\EngineParameters::privateNotUsed
    {
    }
}

class EngineChild
{
    public function getName(): string
    {
        return '';
    }
}

class EngineInheritedChild
{
    public function getName(): string
    {
        return '';
    }
}

class ArrayModel
{
    public function getValue(): string
    {
        return '';
    }
}

class CreateTemplateModel
{
    public function getValue(): string
    {
        return '';
    }
}

class DynamicPropertyModel
{
    public function getValue(): string
    {
        return '';
    }
}

class AppendedModel
{
    public function getValue(): string
    {
        return '';
    }
}

class NestedDimModel
{
    public function getValue(): string
    {
        return '';
    }
}

class CoalesceModel
{
    public function getValue(): string
    {
        return '';
    }
}

class AddedModel
{
    public function getValue(): string
    {
        return '';
    }
}

class ParametersModel
{
    public function getValue(): string
    {
        return '';
    }
}

class TypedTemplate extends Template
{
    public string $title;

    public TypedTemplateModel $model;

    public TypedTemplateDeclaredOnlyModel $declaredOnly; // error: Property LatteProvider\TypedTemplate::$declaredOnly is never written

    public string $basePath;

    public Presenter $presenter;

    public function helperNotUsed(): void // error: Unused LatteProvider\TypedTemplate::helperNotUsed
    {
    }
}

class TypedTemplateModel
{
    public function getValue(): string
    {
        return '';
    }
}

class TypedTemplateDeclaredOnlyModel
{
    public function getValue(): string // error: Unused LatteProvider\TypedTemplateDeclaredOnlyModel::getValue
    {
        return '';
    }
}

class NotInTemplate
{
    public function getValue(): string // error: Unused LatteProvider\NotInTemplate::getValue
    {
        return '';
    }
}

class TemplateAttributesOnly
{
    #[TemplateFilter]
    public function filter(): void
    {
    }

    public function notUsed(): void // error: Unused LatteProvider\TemplateAttributesOnly::notUsed
    {
    }
}

function render(Engine $latte, Template $template, TypedTemplate $typedTemplate): void
{
    $params = new EngineParameters();
    $params->child = new EngineChild();
    $params->inherited = new EngineInheritedChild();

    $latte->render('page.latte', $params);
    $latte->renderToString('page.latte', ['model' => new ArrayModel()]);
    $latte->createTemplate('page.latte', ['model' => new CreateTemplateModel()])->render();

    $template->foo = new DynamicPropertyModel();
    $template->items[] = new AppendedModel();
    $template->nested['key'][] = new NestedDimModel();
    $template->coalesced ??= new CoalesceModel();
    $template->add('added', new AddedModel());
    $template->setParameters(['params' => new ParametersModel()]);

    $typedTemplate->title = 'Title';
    $typedTemplate->model = new TypedTemplateModel();
    $typedTemplate->render();
}
