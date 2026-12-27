package ro.gelateriadamichele.casa.datecs

import ro.gelateriadamichele.casa.nucleu.Bani
import ro.gelateriadamichele.casa.nucleu.CerereBon

/** În ce punct se află un bon început pe casa de marcat. */
enum class StadiuBon {
    /** Urmează (sau a fost trimisă) deschiderea; bonul poate fi deschis pe aparat. */
    DESCHIS,
    /** Comanda de închidere a fost trimisă; nu se știe încă dacă bonul a ieșit. */
    INCHIDERE_TRIMISA,
}

/** Bonul în lucru, salvat pe disc înainte de fiecare pas important. */
data class BonInCurs(
    val cerere: CerereBon,
    val stadiu: StadiuBon,
    /** Numărul raportat de aparat (comanda 76) înainte de deschidere. */
    val numarInainte: Long?,
    /** Numărul raportat de aparat (comanda 76) cât timp bonul nostru era deschis. */
    val numarAsteptat: Long?,
    val restClientBani: Long = 0,
)

/**
 * Jurnalul persistent al bonului în lucru. [confirmaEmis] trebuie să scrie vânzarea în coada
 * de trimitere și să șteargă bonul în lucru ÎN ACEEAȘI tranzacție.
 */
interface JurnalBon {
    fun citeste(): BonInCurs?
    fun salveaza(bon: BonInCurs)
    fun sterge()
    fun confirmaEmis(bon: BonInCurs, numarBon: Long)
}

sealed class RezultatBon {
    /** Aparatul a confirmat închiderea bonului. Singurul caz în care vânzarea este înregistrată. */
    data class Emis(val numarBon: Long, val restClientBani: Long) : RezultatBon()

    /**
     * Bonul NU a fost emis. [bonAnulat]: true = bonul început a fost anulat pe aparat,
     * false = a rămas deschis pe aparat, null = nu s-a ajuns la deschidere.
     */
    data class Esuat(
        val mesaj: String,
        val detaliu: String,
        val bonAnulat: Boolean?,
        val bonDeschisDinainte: Boolean = false,
    ) : RezultatBon()

    /** Nu se știe dacă bonul a ieșit (legătura s-a rupt la închidere). Urmează [EmitereBon.recupereaza]. */
    data class Necunoscut(val mesaj: String, val detaliu: String) : RezultatBon()
}

sealed class RezultatRecuperare {
    object NimicDeFacut : RezultatRecuperare()
    data class Emis(val bon: BonInCurs, val numarBon: Long) : RezultatRecuperare()
    /** Sigur neemis (bonul era încă deschis și a fost anulat, sau nu a fost deschis deloc). */
    data class Neemis(val bon: BonInCurs, val mesaj: String) : RezultatRecuperare()
    /** Aparatul nu a putut lămuri situația: decide vânzătorul, uitându-se la rola de hârtie. */
    data class Nelamurit(val bon: BonInCurs, val stare: StareTranzactie) : RezultatRecuperare()
    /** Bonul a rămas deschis și nu a putut fi nici închis, nici anulat. */
    data class Blocat(val bon: BonInCurs, val mesaj: String, val detaliu: String) : RezultatRecuperare()
}

/**
 * Emiterea unui bon fiscal: 76 → 48 → 76 → 49… → 51 → 53… → 56.
 *
 * Reguli:
 *  - vânzarea se înregistrează DOAR după ce aparatul confirmă închiderea (răspuns 0 la 56);
 *  - la orice eroare înainte de închidere se încearcă anularea (60) și vânzătorul află exact
 *    ce s-a întâmplat;
 *  - dacă legătura se rupe după ce 56 a fost trimis, starea este NECUNOSCUTĂ: nu se emite
 *    nimic din nou până când [recupereaza] nu lămurește situația cu comanda 76.
 */
class EmitereBon(private val casa: CasaDeMarcat, private val jurnal: JurnalBon) {

    private val dialect get() = casa.dialect
    private val cfg get() = casa.config

    fun emite(cerere: CerereBon): RezultatBon {
        // 0. Verificări care nu ating aparatul.
        if (jurnal.citeste() != null) {
            return esuat("Există un bon anterior nelămurit. Verificați-l înainte de a emite altul.", "bon în lucru prezent")
        }
        val total = cerere.totalBani
        if (cerere.linii.isEmpty() || total <= 0) return esuat("Coșul este gol.", "fără linii")
        if (cerere.plati.isEmpty()) return esuat("Nu a fost aleasă nicio plată.", "fără plăți")
        if (cerere.plati.sumOf { it.sumaBani } != total) {
            return esuat("Suma plăților nu este egală cu totalul bonului.", "plăți ${cerere.plati.sumOf { it.sumaBani }} ≠ total $total")
        }
        dialect.verificaConfig(cfg)?.let { return esuat(it, "configurare incompletă") }
        val comenziVanzare: List<Comanda>
        val comenziPlata: List<Comanda>
        try {
            comenziVanzare = cerere.linii.map {
                dialect.vanzare(cfg, it.nume, it.grupaTva, it.pretUnitarBani, it.cantitateMiimi)
            }
            comenziPlata = cerere.plati.map { dialect.plata(cfg, it.cod, maxOf(it.primitBani, it.sumaBani)) }
        } catch (e: IllegalArgumentException) {
            return esuat(e.message ?: "Configurare incompletă.", "mapare lipsă")
        }

        // 1. Starea aparatului înainte de a începe.
        val inainte: StareTranzactie
        try {
            inainte = casa.stareTranzactie()
            val stare = casa.ultimaStare
            if (inainte.deschis || stare?.bonFiscalDeschis == true) {
                return RezultatBon.Esuat(
                    "Pe casa de marcat este deja un bon deschis. Anulați-l, apoi încercați din nou.",
                    "76: bon ${inainte.numar} deschis, ${Bani.formatPret(inainte.sumaBani)}",
                    bonAnulat = null, bonDeschisDinainte = true,
                )
            }
            stare?.blocante?.firstOrNull()?.let { return esuat(it, "stare " + Cadru.inHex(stare.octeti)) }
        } catch (e: Exception) {
            return esuat(mesajPentru(e) + " Bonul nu a fost început.", detaliu(e))
        }

        // 2. Deschidere, linii, subtotal, plăți. Orice eroare → anulare.
        var bon = BonInCurs(cerere, StadiuBon.DESCHIS, inainte.numar, null)
        jurnal.salveaza(bon)
        var rest = 0L
        try {
            casa.cere(dialect.deschideBonFiscal(cfg))
            val curent = casa.stareTranzactie()
            bon = bon.copy(numarAsteptat = curent.numar)
            jurnal.salveaza(bon)

            for (c in comenziVanzare) casa.cere(c)

            val subtotal = dialect.subtotalBani(casa.cere(dialect.subtotal()).campuri)
            if (subtotal != total) {
                throw NepotrivireTotal("Casa de marcat a calculat ${Bani.afiseaza(subtotal)}, iar aplicația ${Bani.afiseaza(total)}.")
            }

            var achitat = false
            for (c in comenziPlata) {
                val r = dialect.rezultatPlata(casa.cere(c).campuri)
                achitat = r.achitatComplet
                rest = r.restClientBani
            }
            if (!achitat) throw NepotrivireTotal("Casa de marcat spune că bonul nu este achitat integral.")
        } catch (e: ExceptieLegatura) {
            // Nu știm în ce stare a rămas bonul pe aparat; sigur însă NU a fost închis, pentru
            // că închiderea nu a fost trimisă. Bonul în lucru rămâne salvat și va fi anulat la
            // reconectare (vezi recupereaza).
            return RezultatBon.Esuat(
                "Legătura cu casa de marcat s-a întrerupt. Bonul NU a fost emis. " +
                    "După reconectare, bonul început va fi anulat automat.",
                detaliu(e), bonAnulat = false,
            )
        } catch (e: Exception) {
            val anulat = incearcaAnularea()
            if (anulat) jurnal.sterge()
            return RezultatBon.Esuat(
                mesajPentru(e) + " Bonul NU a fost emis" +
                    (if (anulat) " și a fost anulat pe casa de marcat."
                    else ", dar a rămas deschis pe casa de marcat. Anulați-l din aplicație sau de la tastatura casei."),
                detaliu(e), bonAnulat = anulat,
            )
        }

        // 3. Închiderea. Din acest punct, o legătură ruptă înseamnă stare necunoscută.
        bon = bon.copy(stadiu = StadiuBon.INCHIDERE_TRIMISA, restClientBani = rest)
        jurnal.salveaza(bon)
        val raspuns = try {
            casa.cere(dialect.inchideBonFiscal())
        } catch (e: ExceptieDispozitiv) {
            // Aparatul a răspuns limpede cu o eroare: bonul nu este închis.
            jurnal.salveaza(bon.copy(stadiu = StadiuBon.DESCHIS))
            val anulat = incearcaAnularea()
            if (anulat) jurnal.sterge()
            return RezultatBon.Esuat(
                mesajPentru(e) + " Bonul NU a fost emis" +
                    (if (anulat) " și a fost anulat pe casa de marcat."
                    else ", dar a rămas deschis pe casa de marcat (plata era deja înregistrată). " +
                        "Închideți-l sau anulați-l de la tastatura casei ori chemați tehnicianul."),
                detaliu(e), bonAnulat = anulat,
            )
        } catch (e: Exception) {
            // Legătură ruptă sau răspuns de neînțeles: nu știm dacă bonul a ieșit.
            return RezultatBon.Necunoscut(
                "Legătura cu casa de marcat s-a întrerupt chiar la închiderea bonului. " +
                    "Nu se știe încă dacă bonul a ieșit. NU emiteți altul până nu se lămurește.",
                detaliu(e),
            )
        }
        // Aparatul a confirmat închiderea: abia acum vânzarea se înregistrează. Dacă scrierea pe
        // disc ar eșua, bonul în lucru rămâne salvat și va fi confirmat la recuperare (76).
        val numar = dialect.numarBon(raspuns.campuri) ?: bon.numarAsteptat ?: 0L
        jurnal.confirmaEmis(bon, numar)
        return RezultatBon.Emis(numar, rest)
    }

    /**
     * Lămurește soarta unui bon rămas în lucru (după o legătură ruptă sau o repornire).
     * Aruncă [ExceptieLegatura] dacă aparatul tot nu răspunde — situația rămâne nelămurită.
     */
    fun recupereaza(): RezultatRecuperare {
        val bon = jurnal.citeste() ?: return RezultatRecuperare.NimicDeFacut
        val acum = casa.stareTranzactie()
        val total = bon.cerere.totalBani

        if (bon.stadiu == StadiuBon.DESCHIS) {
            // Închiderea nu a fost trimisă niciodată: bonul nu a putut ieși.
            if (acum.deschis) {
                try {
                    casa.anuleazaBon()
                } catch (e: ExceptieDispozitiv) {
                    return RezultatRecuperare.Blocat(
                        bon,
                        "Bonul început a rămas deschis pe casa de marcat și nu a putut fi anulat: ${e.message}",
                        e.detaliu,
                    )
                }
            }
            jurnal.sterge()
            return RezultatRecuperare.Neemis(bon, "Bonul început nu a fost emis" + if (acum.deschis) " și a fost anulat." else ".")
        }

        // Stadiu: INCHIDERE_TRIMISA.
        if (acum.deschis) {
            // Comanda de închidere nu a ajuns la aparat. Dacă e achitat, o trimitem din nou
            // (bonul este încă deschis, deci nu poate ieși de două ori).
            if (acum.platitBani >= acum.sumaBani && acum.sumaBani == total) {
                try {
                    val raspuns = casa.cere(dialect.inchideBonFiscal())
                    val numar = dialect.numarBon(raspuns.campuri) ?: acum.numar
                    jurnal.confirmaEmis(bon, numar)
                    return RezultatRecuperare.Emis(bon, numar)
                } catch (_: ExceptieDispozitiv) {
                    // cade mai jos, la anulare
                }
            }
            return try {
                casa.anuleazaBon()
                jurnal.sterge()
                RezultatRecuperare.Neemis(bon, "Bonul nu a fost emis și a fost anulat pe casa de marcat.")
            } catch (e: ExceptieDispozitiv) {
                RezultatRecuperare.Blocat(
                    bon,
                    "Bonul a rămas deschis pe casa de marcat și nu a putut fi nici închis, nici anulat: ${e.message}",
                    e.detaliu,
                )
            }
        }
        if (bon.numarAsteptat != null && acum.numar == bon.numarAsteptat && acum.sumaBani == total) {
            // Aparatul spune că bonul nostru (același număr, aceeași sumă) este închis.
            jurnal.confirmaEmis(bon, acum.numar)
            return RezultatRecuperare.Emis(bon, acum.numar)
        }
        return RezultatRecuperare.Nelamurit(bon, acum)
    }

    /** Vânzătorul a verificat rola: bonul a ieșit, cu numărul citit de pe hârtie. */
    fun confirmaManualEmis(numarBon: Long) = confirmaManual(jurnal, numarBon)

    /** Vânzătorul a verificat rola: bonul nu a ieșit. */
    fun confirmaManualNeemis() = jurnal.sterge()

    private fun incearcaAnularea(): Boolean = try {
        casa.anuleazaBon()
        true
    } catch (_: Exception) {
        false
    }

    private fun esuat(mesaj: String, detaliu: String) = RezultatBon.Esuat(mesaj, detaliu, bonAnulat = null)

    private class NepotrivireTotal(mesaj: String) : Exception(mesaj)

    companion object {
        /** Ca [confirmaManualEmis], fără legătură cu aparatul (decizia vânzătorului, de pe hârtie). */
        fun confirmaManual(jurnal: JurnalBon, numarBon: Long) {
            val bon = jurnal.citeste() ?: return
            jurnal.confirmaEmis(bon, numarBon)
        }

        fun mesajPentru(e: Throwable): String = when (e) {
            is ExceptieDispozitiv -> e.message ?: "Casa de marcat a raportat o eroare."
            is ExceptieLegatura -> "Casa de marcat nu răspunde. Verificați că este pornită și aproape de tabletă."
            is RaspunsNeinteles -> "Casa de marcat a dat un răspuns pe care aplicația nu îl înțelege."
            is NepotrivireTotal -> e.message ?: "Totalul nu se potrivește."
            else -> "A apărut o eroare neașteptată."
        }

        fun detaliu(e: Throwable): String = when (e) {
            is ExceptieDispozitiv -> e.detaliu
            else -> e.javaClass.simpleName + ": " + (e.message ?: "")
        }
    }
}
