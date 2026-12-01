<?php

namespace App\Domains\Docs;

use Dedoc\Scramble\Extensions\TypeToSchemaExtension;
use Dedoc\Scramble\Infer\Definition\PropertyVisibility;
use Dedoc\Scramble\Infer\Scope\GlobalScope;
use Dedoc\Scramble\Infer\Services\ReferenceTypeResolver;
use Dedoc\Scramble\Support\Generator\ClassBasedReference;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Dedoc\Scramble\Support\Generator\Types\Type as OpenApiType;
use Dedoc\Scramble\Support\PhpDoc;
use Dedoc\Scramble\Support\Type\BooleanType;
use Dedoc\Scramble\Support\Type\FloatType;
use Dedoc\Scramble\Support\Type\IntegerRangeType;
use Dedoc\Scramble\Support\Type\IntegerType;
use Dedoc\Scramble\Support\Type\MixedType;
use Dedoc\Scramble\Support\Type\NullType;
use Dedoc\Scramble\Support\Type\ObjectType;
use Dedoc\Scramble\Support\Type\Reference\PropertyFetchReferenceType;
use Dedoc\Scramble\Support\Type\StringType;
use Dedoc\Scramble\Support\Type\Type;
use Dedoc\Scramble\Support\Type\Union;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

class LaravelDataToSchemaExtension extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType
            && class_exists($type->name)
            && is_a($type->name, Data::class, true);
    }

    public function toSchema(Type $type): ?OpenApiType
    {
        if (! $type instanceof ObjectType) {
            return null;
        }

        $definition = $this->infer->index->getClass($type->name);

        if (! $definition) {
            return null;
        }

        $schema = new OpenApiObjectType;
        $required = [];

        foreach ($definition->getData()->properties as $name => $property) {
            if ($property->visibility !== PropertyVisibility::Public) {
                continue;
            }

            $propertyType = ReferenceTypeResolver::getInstance()->resolve(
                new GlobalScope,
                new PropertyFetchReferenceType($type, $name),
            );
            $propertyType = $this->fromNativePropertyType($type->name, $name, $propertyType);
            $isOptional = false;

            if ($propertyType instanceof Union) {
                $propertyTypes = array_values(array_filter(
                    $propertyType->types,
                    function (Type $propertyType) use (&$isOptional): bool {
                        if ($propertyType instanceof ObjectType && is_a($propertyType->name, Optional::class, true)) {
                            $isOptional = true;

                            return false;
                        }

                        return true;
                    },
                ));

                $propertyType = Union::wrap($propertyTypes);
            } elseif ($propertyType instanceof ObjectType && is_a($propertyType->name, Optional::class, true)) {
                $isOptional = true;

                continue;
            }

            $schema->addProperty($name, $this->openApiTransformer->transform($propertyType));
            if (! $isOptional) {
                $required[] = $name;
            }
        }

        if ($schema->properties === []) {
            return null;
        }

        return $schema->setRequired($required);
    }

    private function fromNativePropertyType(string $className, string $propertyName, Type $inferredType): Type
    {
        $property = new ReflectionProperty($className, $propertyName);
        $reflectionType = $property->getType();
        $docComment = $property->getDocComment();
        $formatTags = $docComment ? PhpDoc::parse($docComment)->getTagsByName('@format') : [];
        $format = $formatTags ? array_values($formatTags)[0]->value->value : null;

        if ($reflectionType instanceof ReflectionNamedType) {
            $nativeType = $this->mapNativeType($reflectionType->getName());

            if ($nativeType === null) {
                return $inferredType;
            }

            return $this->applyFormat(
                $this->applyIntegerRange(
                    $reflectionType->allowsNull()
                    ? new Union([$nativeType, new NullType])
                    : $nativeType,
                    $inferredType,
                ),
                $format,
            );
        }

        if (! $reflectionType instanceof ReflectionUnionType) {
            return $inferredType;
        }

        $nativeTypes = [];
        foreach ($reflectionType->getTypes() as $unionType) {
            $nativeType = $this->mapNativeType($unionType->getName());
            if ($nativeType === null) {
                return $inferredType;
            }
            $nativeTypes[] = $nativeType;
        }

        return $this->applyFormat(
            $this->applyIntegerRange(new Union($nativeTypes), $inferredType),
            $format,
        );
    }

    private function applyIntegerRange(Type $nativeType, Type $inferredType): Type
    {
        $range = $this->findIntegerRange($inferredType);
        if ($range === null) {
            return $nativeType;
        }

        if ($nativeType instanceof Union) {
            $nativeType->types = array_map(
                fn (Type $type) => $type instanceof IntegerType
                    ? new IntegerRangeType($range->min, $range->max)
                    : $type,
                $nativeType->types,
            );
        } elseif ($nativeType instanceof IntegerType) {
            return new IntegerRangeType($range->min, $range->max);
        }

        return $nativeType;
    }

    private function findIntegerRange(Type $type): ?IntegerRangeType
    {
        if ($type instanceof IntegerRangeType) {
            return $type;
        }

        if ($type instanceof Union) {
            foreach ($type->types as $unionType) {
                if ($range = $this->findIntegerRange($unionType)) {
                    return $range;
                }
            }
        }

        return null;
    }

    private function applyFormat(Type $type, ?string $format): Type
    {
        if ($format === null) {
            return $type;
        }

        if ($type instanceof Union) {
            foreach ($type->types as $unionType) {
                $this->applyFormat($unionType, $format);
            }
        } elseif ($type instanceof IntegerType || $type instanceof StringType) {
            $type->setAttribute('format', $format);
        }

        return $type;
    }

    private function mapNativeType(string $nativeType): ?Type
    {
        return match ($nativeType) {
            'bool' => new BooleanType,
            'float' => new FloatType,
            'int' => new IntegerType,
            'null' => new NullType,
            'object' => new MixedType,
            'string' => new StringType,
            default => is_a($nativeType, \DateTimeInterface::class, true)
                ? new StringType
                : (class_exists($nativeType) ? new ObjectType($nativeType) : null),
        };
    }

    public function reference(ObjectType $type): ?Reference
    {
        return ClassBasedReference::create('schemas', $type->name, $this->components);
    }
}
