<?php

namespace Jgroup\BankID\Signature;

use SensitiveParameter;
use SimpleXMLElement;

/**
 * What the user signed, read from BankID's XML signature. BankID has verified the signature
 * itself before returning it; this only reads its content.
 *
 * @see https://developers.bankid.com/how-to-guides/verifying-signatures
 */
final readonly class DigitalSignature
{
    private const SIGNED_DATA = '/digsig:Signature/digsig:Object/bidsig:bankIdSignedData';

    /**
     * @param  string|null  $usage  Identification or Signing
     * @param  string|null  $userVisibleData  the text, decoded
     * @param  string|null  $userNonVisibleData  the data that was not shown, decoded
     */
    public function __construct(
        public ?string $usage = null,
        public ?string $userVisibleData = null,
        public ?string $userNonVisibleData = null,
    ) {}

    /**
     * @param  string  $signature  as in the completion data: base64-encoded XML
     *
     * @throws UnreadableSignatureException
     */
    public static function fromBase64(#[SensitiveParameter] string $signature): self
    {
        $xml = base64_decode($signature, true);

        if ($xml === false || $xml === '') {
            throw new UnreadableSignatureException('The BankID signature is not valid base64.');
        }

        $document = self::parse($xml);

        return new self(
            self::value($document, 'bidsig:clientInfo/bidsig:funcId'),
            self::decoded($document, 'bidsig:usrVisibleData'),
            self::decoded($document, 'bidsig:usrNonVisibleData'),
        );
    }

    private static function parse(#[SensitiveParameter] string $xml): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $document = simplexml_load_string($xml, options: LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($document === false) {
            throw new UnreadableSignatureException('The BankID signature is not valid XML.');
        }

        $document->registerXPathNamespace('digsig', 'http://www.w3.org/2000/09/xmldsig#');
        $document->registerXPathNamespace('bidsig', 'http://www.bankid.com/signature/v1.0.0/types');

        return $document;
    }

    private static function value(SimpleXMLElement $document, string $path): ?string
    {
        $elements = $document->xpath(self::SIGNED_DATA.'/'.$path) ?: [];

        return isset($elements[0]) ? (string) $elements[0] : null;
    }

    private static function decoded(SimpleXMLElement $document, string $path): ?string
    {
        $value = self::value($document, $path);

        if ($value === null) {
            return null;
        }

        $decoded = base64_decode($value, true);

        return $decoded !== false ? $decoded : throw new UnreadableSignatureException('The BankID signature has content that is not valid base64.');
    }
}
