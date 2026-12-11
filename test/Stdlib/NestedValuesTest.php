<?php

declare(strict_types=1);

namespace JieldTest\Stdlib;

use ArrayObject;
use Jield\Form\Annotation\ElementAnnotationsListener;
use Jield\Form\Annotation\Filter;
use Jield\Form\Annotation\Required;
use Laminas\EventManager\Event;
use Laminas\Stdlib\ArrayObject as SpecArrayObject;
use PHPUnit\Framework\TestCase;

final class NestedValuesTest extends TestCase
{
    public function testFilterAnnotationsPreserveSiblingsAndAppendInOrder(): void
    {
        $inputSpec = new ArrayObject(['name' => 'field']);
        $listener = new ElementAnnotationsListener();

        foreach (['StringTrim', 'StripTags'] as $name) {
            $event = new Event(params: ['inputSpec' => $inputSpec, 'annotation' => new Filter($name)]);
            $listener->handleFilterAnnotation($event);
        }

        self::assertSame(
            [
                'name' => 'field',
                'filters' => [['name' => 'StringTrim'], ['name' => 'StripTags']],
            ],
            $inputSpec->getArrayCopy(),
        );
    }

    public function testRequiredAnnotationKeepsArrayAccessSpecifications(): void
    {
        $attributes = new SpecArrayObject(['class' => 'input']);
        $spec = new SpecArrayObject(['name' => 'field', 'attributes' => $attributes]);
        $elementSpec = new SpecArrayObject(['spec' => $spec]);
        $inputSpec = new ArrayObject();
        $event = new Event(params: [
            'annotation' => new Required(),
            'elementSpec' => $elementSpec,
            'inputSpec' => $inputSpec,
        ]);

        new ElementAnnotationsListener()->handleRequiredAnnotation($event);

        self::assertTrue($inputSpec['required']);
        self::assertSame($spec, $elementSpec['spec']);
        self::assertSame($attributes, $spec['attributes']);
        self::assertSame(['class' => 'input', 'required' => 'required'], $attributes->getArrayCopy());
    }
}
