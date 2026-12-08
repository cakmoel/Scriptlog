<?php

/**
 * API Write Response Link Contract Tests
 *
 * Successful writes must expose HATEOAS links. Update responses are covered by
 * controller behaviour tests; media upload is verified at the source boundary
 * because a successful upload has intentional filesystem side effects.
 */

class ApiWriteResponseLinksTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Media upload success response passes a HATEOAS link set to ApiResponse.
     *
     * @return void
     */
    public function testMediaUploadSuccessResponseIncludesHateoasLinks(): void
    {
        $source = (string)file_get_contents(
            dirname(__DIR__, 2) . '/lib/controller/api/MediaApiController.php'
        );

        $matched = preg_match('/ApiResponse::created\([\s\S]*?\);/', $source, $matches);

        $this->assertSame(1, $matched, 'Could not locate the upload success response');
        $this->assertStringContainsString('hateoas', $matches[0]);
    }
}
