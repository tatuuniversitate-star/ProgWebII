<?php

declare(strict_types=1);

namespace App\Domain;

/** Cele 15 elemente ale setului Dublin Core simplu (DCMES 1.1, ISO 15836). */
enum ElementDublinCore: string
{
    case Title = 'title';
    case Creator = 'creator';
    case Subject = 'subject';
    case Description = 'description';
    case Publisher = 'publisher';
    case Contributor = 'contributor';
    case Date = 'date';
    case Type = 'type';
    case Format = 'format';
    case Identifier = 'identifier';
    case Source = 'source';
    case Language = 'language';
    case Relation = 'relation';
    case Coverage = 'coverage';
    case Rights = 'rights';

    public const string NAMESPACE_URI = 'http://purl.org/dc/elements/1.1/';

    /** Vocabularul controlat DCMI Type, recomandat pentru elementul „type”. */
    public const array TIPURI_DCMI = [
        'Collection', 'Dataset', 'Event', 'Image', 'InteractiveResource', 'MovingImage',
        'PhysicalObject', 'Service', 'Software', 'Sound', 'StillImage', 'Text',
    ];

    public function prefixat(): string
    {
        return 'dc:' . $this->value;
    }

    public function uri(): string
    {
        return self::NAMESPACE_URI . $this->value;
    }

    /** Acceptă „dc:title”, „title” sau „Title”. */
    public static function dinCheie(string $cheie): ?self
    {
        $cheie = strtolower(trim($cheie));
        if (str_starts_with($cheie, 'dc:')) {
            $cheie = substr($cheie, 3);
        }

        return self::tryFrom($cheie);
    }

    public function eticheta(): string
    {
        return match ($this) {
            self::Title => 'Titlu',
            self::Creator => 'Creator',
            self::Subject => 'Subiect',
            self::Description => 'Descriere',
            self::Publisher => 'Editor',
            self::Contributor => 'Contribuitor',
            self::Date => 'Dată',
            self::Type => 'Tip',
            self::Format => 'Format',
            self::Identifier => 'Identificator',
            self::Source => 'Sursă',
            self::Language => 'Limbă',
            self::Relation => 'Relație',
            self::Coverage => 'Acoperire',
            self::Rights => 'Drepturi',
        };
    }

    public function explicatie(): string
    {
        return match ($this) {
            self::Title => 'Numele sub care este cunoscută resursa (titluri alternative).',
            self::Creator => 'Autorul sau meșterul care a creat obiectul.',
            self::Subject => 'Tema sau cuvintele-cheie ale resursei.',
            self::Description => 'Rezumat sau descriere suplimentară.',
            self::Publisher => 'Entitatea care pune resursa la dispoziție.',
            self::Contributor => 'Persoane sau instituții care au contribuit.',
            self::Date => 'Un moment asociat resursei (creare, descoperire).',
            self::Type => 'Natura resursei, din vocabularul DCMI Type.',
            self::Format => 'Material, dimensiuni sau tip media (ex.: ceramică; 12 cm).',
            self::Identifier => 'Cod unic: cotă de inventar, URI, ISBN.',
            self::Source => 'Resursa din care provine (colecție, publicație).',
            self::Language => 'Limba conținutului (ro, en, la).',
            self::Relation => 'O resursă înrudită.',
            self::Coverage => 'Locul sau perioada la care se referă resursa.',
            self::Rights => 'Drepturile asupra resursei (licență).',
        };
    }
}
