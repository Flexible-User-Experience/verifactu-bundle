<?php

declare(strict_types=1);

namespace FlexibleUx\VerifactuBundle\Handler;

use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Exception\ValidationException;
use Endroid\QrCode\Label\Font\OpenSans;
use Endroid\QrCode\Label\Label;
use Endroid\QrCode\Label\LabelAlignment;
use Endroid\QrCode\Label\Margin\Margin;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\Result\ResultInterface;
use FlexibleUx\VerifactuBundle\Contract\AeatResponseInterface;
use FlexibleUx\VerifactuBundle\Contract\InvoiceIdentifierInterface;
use FlexibleUx\VerifactuBundle\Contract\RegistrationRecordInterface;
use FlexibleUx\VerifactuBundle\Dto\AeatResponseDto;
use FlexibleUx\VerifactuBundle\Dto\RegistrationRecordDto;
use FlexibleUx\VerifactuBundle\Factory\AeatResponseFactory;
use FlexibleUx\VerifactuBundle\Factory\InvoiceIdentifierFactory;
use FlexibleUx\VerifactuBundle\Factory\RegistrationRecordFactory;
use josemmo\Verifactu\Models\Responses\ResponseStatus;
use josemmo\Verifactu\Services\QrGenerator;
use Psr\Log\LoggerInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Zxing\QrReader;

final readonly class QrCodeHandler
{
    // Mandatory, case-sensitive legal text label. It must ALWAYS precede the code, placed above it,
    // so it is never rendered into the image: laying it out is up to whoever prints the invoice.
    public const QR_CODE_TRIBUTARY_LEGAL_LABEL = 'QR tributario:';
    // Mandatory, case-sensitive legal text label, only allowed when the SIF operates in Veri*Factu
    // mode. The law puts it right below the code, which is where the image itself carries it.
    public const QR_CODE_VERI_FACTU_LEGAL_LABEL = 'VERI*FACTU';
    // Downscaled copies the generated image is read back on, tried in order until one decodes.
    // The khanamiryan decoder cannot read renders bigger than ~500px, but the size it does read is
    // not a property of the image: the very same symbol decodes at 250px and fails at 300px, so a
    // single scale turns the check into a coin toss. Cheapest and most reliable scales come first.
    private const QR_CODE_READBACK_SCALES = [250, 200, 300, 150];
    private const TOTAL_AMOUNT_PATTERN = '/^-?\d{1,12}\.\d{2}$/';
    private QrGenerator $qrGenerator;

    public function __construct(
        private array $aeatClientConfig,
        private InvoiceIdentifierFactory $invoiceIdentifierFactory,
        private RegistrationRecordFactory $registrationRecordFactory,
        private AeatResponseFactory $aeatResponseFactory,
        private ?LoggerInterface $logger = null,
        private bool $isStrictQrCodeValidation = false,
    ) {
        $this->qrGenerator = new QrGenerator();
        $this->qrGenerator->setProduction($this->aeatClientConfig['is_prod_environment']);
        $this->qrGenerator->setOnlineMode($this->aeatClientConfig['is_verifactu_mode']);
    }

    /**
     * Build the AEAT QR code URL of an invoice, the only data a legal QR code carries. It depends exclusively on
     * the invoice identifier & total amount, so it can be built before sending the record to AEAT, when the SIF
     * operates in "No Veri*Factu" mode (no AEAT response exists at all) or when reprinting an already sent invoice.
     *
     * @throws ValidationFailedException if the record data does not fulfill the bundle DTO asserts
     */
    public function buildQrCodeUrlFromRegistrationRecordInterface(RegistrationRecordInterface $registrationRecordInterface): string
    {
        return $this->buildQrCodeUrlFromRegistrationRecordDto($this->registrationRecordFactory->makeValidatedRegistrationRecordDtoFromInterface($registrationRecordInterface));
    }

    public function buildQrCodeUrlFromRegistrationRecordDto(RegistrationRecordDto $registrationRecordDto): string
    {
        return $this->buildQrCodeUrl(
            $registrationRecordDto->getInvoiceIdentifier()->getIssuerId(),
            $registrationRecordDto->getInvoiceIdentifier()->getInvoiceNumber(),
            $registrationRecordDto->getInvoiceIdentifier()->getIssueDate(),
            $registrationRecordDto->getTotalAmount()
        );
    }

    /**
     * Build the AEAT QR code URL out of the invoice identifier & total amount alone, the lightest way to rebuild
     * the QR code of an invoice from persisted data without holding a whole registration record.
     *
     * @throws ValidationFailedException if the invoice identifier data does not fulfill the bundle DTO asserts
     * @throws \InvalidArgumentException if the total amount is not a "-?0.00" formatted decimal
     */
    public function buildQrCodeUrlFromInvoiceIdentifierInterface(InvoiceIdentifierInterface $invoiceIdentifierInterface, string $totalAmount): string
    {
        $invoiceIdentifierDto = $this->invoiceIdentifierFactory->makeValidatedInvoiceIdentifierDtoFromInterface($invoiceIdentifierInterface);

        return $this->buildQrCodeUrl(
            $invoiceIdentifierDto->getIssuerId(),
            $invoiceIdentifierDto->getInvoiceNumber(),
            $invoiceIdentifierDto->getIssueDate(),
            $totalAmount
        );
    }

    /**
     * @throws \InvalidArgumentException if the total amount is not a "-?0.00" formatted decimal
     */
    public function buildQrCodeUrl(string $issuerId, string $invoiceNumber, \DateTimeInterface $issueDate, string $totalAmount): string
    {
        if (1 !== preg_match(self::TOTAL_AMOUNT_PATTERN, $totalAmount)) {
            throw new \InvalidArgumentException(\sprintf('The QR code total amount "%s" must be a decimal with two mandatory decimal digits, e.g. "121.00".', $totalAmount));
        }

        return $this->qrGenerator->from($issuerId, $invoiceNumber, $issueDate, $totalAmount);
    }

    /**
     * @throws ValidationFailedException if the record data does not fulfill the bundle DTO asserts
     * @throws \RuntimeException
     * @throws ValidationException       only when strict QR code validation was explicitly opted into and the bundled decoder can not read the generated image back
     */
    public function buildQrCodeAsPngImageFromRegistrationRecordInterface(RegistrationRecordInterface $registrationRecordInterface): ResultInterface
    {
        return $this->buildQrCodeAsPngImageFromUrl($this->buildQrCodeUrlFromRegistrationRecordInterface($registrationRecordInterface));
    }

    /**
     * @throws \RuntimeException
     * @throws ValidationException only when strict QR code validation was explicitly opted into and the bundled decoder can not read the generated image back
     */
    public function buildQrCodeAsPngImageFromRegistrationRecordDto(RegistrationRecordDto $registrationRecordDto): ResultInterface
    {
        return $this->buildQrCodeAsPngImageFromUrl($this->buildQrCodeUrlFromRegistrationRecordDto($registrationRecordDto));
    }

    /**
     * @throws ValidationFailedException if the invoice identifier data does not fulfill the bundle DTO asserts
     * @throws \InvalidArgumentException if the total amount is not a "-?0.00" formatted decimal
     * @throws \RuntimeException
     * @throws ValidationException       only when strict QR code validation was explicitly opted into and the bundled decoder can not read the generated image back
     */
    public function buildQrCodeAsPngImageFromInvoiceIdentifierInterface(InvoiceIdentifierInterface $invoiceIdentifierInterface, string $totalAmount): ResultInterface
    {
        return $this->buildQrCodeAsPngImageFromUrl($this->buildQrCodeUrlFromInvoiceIdentifierInterface($invoiceIdentifierInterface, $totalAmount));
    }

    /**
     * @throws \RuntimeException
     * @throws ValidationException only when strict QR code validation was explicitly opted into and the bundled decoder can not read the generated image back
     */
    public function buildQrCodeAsPngImageFromRegistrationRecordAndAeatResponseInterfaces(RegistrationRecordInterface $registrationRecordInterface, AeatResponseInterface $aeatResponseInterface): ResultInterface
    {
        $registrationRecordDto = $this->registrationRecordFactory->makeValidatedRegistrationRecordDtoFromInterface($registrationRecordInterface);
        $aeatResponseDto = $this->aeatResponseFactory->makeValidatedAeatResponseDtoFromInterface($aeatResponseInterface);

        return $this->buildQrCodeAsPngImageFromRegistrationRecordAndAeatResponseDtos($registrationRecordDto, $aeatResponseDto);
    }

    /**
     * @throws \RuntimeException
     * @throws ValidationException only when strict QR code validation was explicitly opted into and the bundled decoder can not read the generated image back
     */
    public function buildQrCodeAsPngImageFromRegistrationRecordAndAeatResponseDtos(RegistrationRecordDto $registrationRecordDto, AeatResponseDto $aeatResponseDto): ResultInterface
    {
        if (ResponseStatus::Incorrect === $aeatResponseDto->getStatus()) {
            throw new \RuntimeException('AEAT response status can not be incorrect');
        }
        if (is_null($aeatResponseDto->getCsv())) {
            throw new \RuntimeException('AEAT CSV response can not be null');
        }

        return $this->buildQrCodeAsPngImageFromRegistrationRecordDto($registrationRecordDto);
    }

    /**
     * @throws ValidationException only when strict QR code validation was explicitly opted into and the bundled decoder can not read the generated image back
     */
    private function buildQrCodeAsPngImageFromUrl(string $qrCodeUrlData): ResultInterface
    {
        $writer = new PngWriter();
        $qrCode = new QrCode(
            data: $qrCodeUrlData,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 850,
            margin: 48,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255)
        );
        // Only the Veri*Factu legend belongs inside the image, because it is the only one the law
        // places below the code. A SIF that emits non verifiable invoices carries no legend at all
        // there, and gets a bare code: its single label, "QR tributario:", goes above the code and
        // is the caller's to draw, so rendering it under the code made the invoice illegal on both
        // counts, misplaced here and duplicated by a caller doing it right.
        $label = $this->aeatClientConfig['is_verifactu_mode'] ? new Label(
            text: self::QR_CODE_VERI_FACTU_LEGAL_LABEL,
            font: new OpenSans(size: 96),
            alignment: LabelAlignment::Center,
            margin: new Margin(0, 0, 24, 0),
            textColor: new Color(0, 0, 0)
        ) : null;
        $result = $writer->write(
            qrCode: $qrCode,
            label: $label,
            options: [
                PngWriter::WRITER_OPTION_COMPRESSION_LEVEL => 0,
            ]
        );
        if (!$this->isQrCodeResultReadableBack($result->getString(), $qrCodeUrlData)) {
            $this->reportUnreadableQrCodeResult($qrCodeUrlData);
        }

        return $result;
    }

    /**
     * Read the generated image back to catch a genuinely broken render before it reaches an invoice.
     *
     * The bundled PHP decoder is NOT an authority on whether a QR code is readable: it false negatives
     * on perfectly valid Medium error correction level symbols that ZXing-C++ and any phone camera do
     * decode, and whether it succeeds depends on the scale it is handed rather than on the symbol, so
     * the same image can fail at 300px and read at 250px. Hence several scales are tried before giving
     * up, and giving up is never fatal on its own: see reportUnreadableQrCodeResult().
     */
    private function isQrCodeResultReadableBack(string $pngImage, string $expectedData): bool
    {
        foreach (self::QR_CODE_READBACK_SCALES as $scale) {
            if ($expectedData === $this->readQrCodePngImageBackAtScale($pngImage, $scale)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string|null the decoded data, or null when this attempt did not decode anything at all
     */
    private function readQrCodePngImageBackAtScale(string $pngImage, int $scale): ?string
    {
        try {
            $image = imagecreatefromstring($pngImage);
            if (false === $image) {
                return null;
            }
            $scaledImage = imagescale($image, $scale);
            if (false === $scaledImage) {
                return null;
            }
            ob_start();
            try {
                imagepng($scaledImage);
                $scaledBlob = (string) ob_get_contents();
            } finally {
                ob_end_clean();
            }
            $readData = (new QrReader($scaledBlob, QrReader::SOURCE_TYPE_BLOB, false))->text();

            return \is_string($readData) ? $readData : null;
        } catch (\Throwable) {
            // a decoder or GD failure is one more unsuccessful attempt, never a failed invoice
            return null;
        }
    }

    /**
     * Report an image no read attempt could decode WITHOUT aborting the build, because the decoder
     * being unable to read a symbol is not proof that the symbol is unreadable, and a legal invoice
     * must not be left unprintable (nor its record unremitted) by a false negative of a PHP library.
     * Raising the error correction level above Medium would silence these, but the AEAT technical
     * specification and the Art. 13 RD 1007/2023 statement this bundle generates both pin it to M.
     *
     * @throws ValidationException only when strict QR code validation was explicitly opted into
     */
    private function reportUnreadableQrCodeResult(string $qrCodeUrlData): void
    {
        $message = \sprintf(
            'The bundled QR code decoder could not read the generated PNG image of "%s" back at any of the %s px validation scales. This is most likely a false negative of the PHP decoder rather than an unreadable code, so the image was returned unchanged: verify it with an external reader before reprinting the invoice.',
            $qrCodeUrlData,
            implode('/', self::QR_CODE_READBACK_SCALES)
        );
        if ($this->isStrictQrCodeValidation) {
            throw new ValidationException($message);
        }
        $this->logger?->warning($message, ['qr_code_url' => $qrCodeUrlData]);
    }
}
