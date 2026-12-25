<?php

declare(strict_types=1);

namespace App\Tests\Api\Search;

use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Attribute\InstrumentFactory;
use App\Tests\Factory\Attribute\StyleFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\Uuid;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * An instrument or a style that is not an id, or a point that is not on the map, is the caller's mistake,
 * never a 500 (#1141, #1579). Both the search and its widening read these parameters the same way.
 */
#[ResetDatabase]
class MusicianSearchInvalidParameterTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const string UNKNOWN_ID = '00000000-0000-4000-8000-000000000000';

    /** @return iterable<string, array{string, string, string, string}> */
    public static function malformedParameters(): iterable
    {
        foreach (['/api/musicians/search', '/api/musicians/search/widen'] as $endpoint) {
            yield $endpoint . ', an instrument that is not an id' => [$endpoint, 'instrument=abc', 'instrument', "L'instrument n'est pas valide"];
            yield $endpoint . ', an instrument with a null byte' => [$endpoint, 'instrument=abc%00', 'instrument', "L'instrument n'est pas valide"];
            yield $endpoint . ', an instrument given as a list' => [$endpoint, 'instrument[]=abc', 'instrument', "L'instrument n'est pas valide"];
            yield $endpoint . ', a style that is not an id' => [$endpoint, 'styles[]=abc', 'styles', "Le style n'est pas valide"];
            yield $endpoint . ', a style given alone' => [$endpoint, 'styles=abc', 'styles', "Le style n'est pas valide"];
            yield $endpoint . ', an empty instrument' => [$endpoint, 'instrument=', 'instrument', "L'instrument n'est pas valide"];
            // Well-formed ids in a shape the filter cannot take: one instrument, a plain list of styles.
            yield $endpoint . ', several instruments' => [$endpoint, 'instrument[]=' . self::UNKNOWN_ID, 'instrument', "L'instrument n'est pas valide"];
            yield $endpoint . ', a keyed instrument' => [$endpoint, 'instrument[a]=' . self::UNKNOWN_ID, 'instrument', "L'instrument n'est pas valide"];
            yield $endpoint . ', keyed styles' => [$endpoint, 'styles[a]=' . self::UNKNOWN_ID, 'styles', "Le style n'est pas valide"];
        }
    }

    #[DataProvider('malformedParameters')]
    public function test_a_malformed_id_is_refused(string $endpoint, string $query, string $parameter, string $message): void
    {
        $this->client->request('GET', $endpoint . '?type=2&' . $query);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Uuid::INVALID_CHARACTERS_ERROR,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                ['propertyPath' => $parameter, 'message' => $message, 'code' => Uuid::INVALID_CHARACTERS_ERROR],
            ],
            'detail' => $parameter . ': ' . $message,
            'description' => $parameter . ': ' . $message,
            'type' => '/validation_errors/' . Uuid::INVALID_CHARACTERS_ERROR,
            'title' => 'An error occurred',
        ]);
    }

    /** @return iterable<string, array{string, string, string, string, string}> */
    public static function invalidPoints(): iterable
    {
        foreach (self::endpoints() as $name => [$endpoint]) {
            yield $name . ', a latitude above 90' => [$endpoint, 'latitude=200&longitude=4.35', 'latitude', 'La latitude doit être comprise entre -90 et 90', Range::NOT_IN_RANGE_ERROR];
            yield $name . ', a latitude below -90' => [$endpoint, 'latitude=-90.5&longitude=4.35', 'latitude', 'La latitude doit être comprise entre -90 et 90', Range::NOT_IN_RANGE_ERROR];
            yield $name . ', a latitude too large for a number' => [$endpoint, 'latitude=1e999&longitude=4.35', 'latitude', 'La latitude doit être comprise entre -90 et 90', Range::NOT_IN_RANGE_ERROR];
            yield $name . ', a latitude that is not a number' => [$endpoint, 'latitude=abc&longitude=4.35', 'latitude', 'La latitude est invalide', Range::INVALID_CHARACTERS_ERROR];
            yield $name . ', an empty latitude' => [$endpoint, 'latitude=&longitude=4.35', 'latitude', 'La latitude est invalide', Range::INVALID_CHARACTERS_ERROR];
            yield $name . ', a latitude given as a list' => [$endpoint, 'latitude[]=50.85&longitude=4.35', 'latitude', 'La latitude est invalide', Range::INVALID_CHARACTERS_ERROR];
            yield $name . ', a longitude above 180' => [$endpoint, 'latitude=50.85&longitude=180.5', 'longitude', 'La longitude doit être comprise entre -180 et 180', Range::NOT_IN_RANGE_ERROR];
            yield $name . ', a longitude below -180' => [$endpoint, 'latitude=50.85&longitude=-181', 'longitude', 'La longitude doit être comprise entre -180 et 180', Range::NOT_IN_RANGE_ERROR];
            yield $name . ', a longitude that is not a number' => [$endpoint, 'latitude=50.85&longitude=abc', 'longitude', 'La longitude est invalide', Range::INVALID_CHARACTERS_ERROR];
        }
    }

    #[DataProvider('invalidPoints')]
    public function test_a_point_that_is_not_on_the_map_is_refused(string $endpoint, string $query, string $parameter, string $message, string $code): void
    {
        $this->client->request('GET', $endpoint . '?type=2&radius=10&' . $query);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . $code,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                ['propertyPath' => $parameter, 'message' => $message, 'code' => $code],
            ],
            'detail' => $parameter . ': ' . $message,
            'description' => $parameter . ': ' . $message,
            'type' => '/validation_errors/' . $code,
            'title' => 'An error occurred',
        ]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidPages(): iterable
    {
        yield 'zero' => ['0', Range::NOT_IN_RANGE_ERROR];
        yield 'past the last one' => ['1001', Range::NOT_IN_RANGE_ERROR];
        yield 'too large for a number' => ['99999999999999999999', Range::NOT_IN_RANGE_ERROR];
        yield 'negative' => ['-1', Regex::REGEX_FAILED_ERROR];
        yield 'not a number' => ['deux', Regex::REGEX_FAILED_ERROR];
    }

    #[DataProvider('invalidPages')]
    public function test_a_page_out_of_range_is_refused(string $page, string $code): void
    {
        $this->client->request('GET', '/api/musicians/search?type=2&page=' . $page);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . $code,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                ['propertyPath' => 'page', 'message' => "Le numéro de page n'est pas valide", 'code' => $code],
            ],
            'detail' => "page: Le numéro de page n'est pas valide",
            'description' => "page: Le numéro de page n'est pas valide",
            'type' => '/validation_errors/' . $code,
            'title' => 'An error occurred',
        ]);
    }

    public function test_a_text_search_without_its_term_is_refused(): void
    {
        $this->client->request('GET', '/api/musicians/filters');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/ad32d13f-c3d4-423b-909a-857b961eb720',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'search',
                    'message' => 'Saisis un terme de recherche',
                    'code' => 'ad32d13f-c3d4-423b-909a-857b961eb720',
                ],
            ],
            'detail' => 'search: Saisis un terme de recherche',
            'description' => 'search: Saisis un terme de recherche',
            'type' => '/validation_errors/ad32d13f-c3d4-423b-909a-857b961eb720',
            'title' => 'An error occurred',
        ]);
    }

    /** @return iterable<string, array{string}> */
    public static function endpoints(): iterable
    {
        yield 'search' => ['/api/musicians/search'];
        yield 'widening' => ['/api/musicians/search/widen'];
    }

    #[DataProvider('endpoints')]
    public function test_an_unknown_instrument_is_not_found(string $endpoint): void
    {
        $this->client->request('GET', $endpoint . '?type=2&instrument=' . self::UNKNOWN_ID);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Instrument introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Instrument introuvable',
        ]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function acceptedShapes(): iterable
    {
        foreach (self::endpoints() as $name => [$endpoint]) {
            yield $name . ', a known instrument' => [$endpoint, 'instrument={drum}'];
            yield $name . ', a style given once' => [$endpoint, 'styles={rock}'];
            yield $name . ', a list of styles' => [$endpoint, 'styles[]={rock}'];
            // Skipped by the lookup rather than refused: the search simply finds nothing for it.
            yield $name . ', an unknown style in a list' => [$endpoint, 'styles[]=' . self::UNKNOWN_ID];
        }
    }

    #[DataProvider('acceptedShapes')]
    public function test_a_well_formed_filter_is_accepted(string $endpoint, string $query): void
    {
        $drum = InstrumentFactory::new()->asDrum()->create();
        $rock = StyleFactory::new()->asRock()->create();

        $this->client->request('GET', $endpoint . '?type=2&' . strtr($query, ['{drum}' => (string) $drum->id, '{rock}' => (string) $rock->id]));

        $this->assertResponseIsSuccessful();
    }
}
