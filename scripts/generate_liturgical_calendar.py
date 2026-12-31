#!/usr/bin/env python3
"""
Deterministic USCCB Liturgical Calendar Generator (General Roman + US Proper Calendar).

Generates clean, gap-free JSON files compatible with the drm-catholic
`liturgical_calendar_events` schema for:
  - Liturgical Year 2027: 2026-11-29 through 2027-11-27 (364 days)
  - Liturgical Year 2028 (through Octave of Easter): 2027-11-28 through 2028-04-23 (148 days)

Usage:
    python scripts/generate_liturgical_calendar.py
"""

from __future__ import annotations

import datetime as dt
import json
import os
from typing import Any

# ── Liturgical color hex mapping (matches App\Models\LiturgicalCalendarEvent) ──
COLOR_HEX = {
    "violet": "#6f42c1",
    "white": "#f8f9fa",
    "red": "#dc3545",
    "green": "#198754",
    "rose": "#e83e8c",
}

RANK_PRIORITY = {
    "solemnity": 1,
    "feast": 2,
    "memorial": 3,
    "optional_memorial": 4,
    "weekday": 5,
}

ORDINAL_WORDS = {
    1: "First", 2: "Second", 3: "Third", 4: "Fourth", 5: "Fifth",
    6: "Sixth", 7: "Seventh", 8: "Eighth", 9: "Ninth", 10: "Tenth",
    11: "Eleventh", 12: "Twelfth", 13: "Thirteenth", 14: "Fourteenth",
    15: "Fifteenth", 16: "Sixteenth", 17: "Seventeenth", 18: "Eighteenth",
    19: "Nineteenth", 20: "Twentieth", 21: "Twenty-First", 22: "Twenty-Second",
    23: "Twenty-Third", 24: "Twenty-Fourth", 25: "Twenty-Fifth",
    26: "Twenty-Sixth", 27: "Twenty-Seventh", 28: "Twenty-Eighth",
    29: "Twenty-Ninth", 30: "Thirtieth", 31: "Thirty-First",
    32: "Thirty-Second", 33: "Thirty-Third", 34: "Thirty-Fourth",
}

ORDINAL_UPPER = {k: v.upper() for k, v in ORDINAL_WORDS.items()}

OCTAVE_WORDS = {
    2: "Second", 3: "Third", 4: "Fourth", 5: "Fifth", 6: "Sixth", 7: "Seventh",
}


def computus_easter(year: int) -> dt.date:
    """Anonymous Gregorian algorithm (Meeus/Jones/Butcher) for Easter Sunday."""
    a = year % 19
    b = year // 100
    c = year % 100
    d = b // 4
    e = b % 4
    f = (b + 8) // 25
    g = (b - f + 1) // 3
    h = (19 * a + b - d - g + 15) % 30
    i = c // 4
    k = c % 4
    l = (32 + 2 * e + 2 * i - h - k) % 7
    m = (a + 11 * h + 22 * l) // 451
    month = (h + l - 7 * m + 114) // 31
    day = ((h + l - 7 * m + 114) % 31) + 1
    return dt.date(year, month, day)


def first_sunday_of_advent(lit_year: int) -> dt.date:
    """First Sunday of Advent for liturgical year `lit_year` (falls in Nov/Dec of `lit_year - 1`)."""
    christmas = dt.date(lit_year - 1, 12, 25)
    # Days back to the 4th Sunday of Advent (Sunday on or before Dec 24)
    offset = (christmas.weekday() + 1) % 7  # Sun=0, Mon=1, ..., Sat=6
    if offset == 0:
        offset = 7
    fourth_advent = christmas - dt.timedelta(days=offset)
    return fourth_advent - dt.timedelta(days=21)


def epiphany_us(year: int) -> dt.date:
    """US Epiphany: Sunday between Jan 2 and Jan 8 inclusive."""
    d = dt.date(year, 1, 2)
    while d.weekday() != 6:  # Sunday
        d += dt.timedelta(days=1)
    return d


def baptism_of_the_lord_us(year: int) -> dt.date:
    """US Baptism of the Lord: Sunday after Epiphany (or Monday Jan 8/9 if Epiphany is Jan 7/8)."""
    epi = epiphany_us(year)
    if epi.day >= 7:
        return epi + dt.timedelta(days=1)
    return epi + dt.timedelta(days=7)


def holy_family(year: int) -> dt.date:
    """Sunday within the Octave of Christmas; or Dec 30 if Christmas falls on Sunday."""
    xmas = dt.date(year, 12, 25)
    if xmas.weekday() == 6:  # Sunday
        return dt.date(year, 12, 30)
    days_to_sunday = 6 - xmas.weekday()
    return xmas + dt.timedelta(days=days_to_sunday)


def thanksgiving_us(year: int) -> dt.date:
    """Fourth Thursday of November."""
    nov1 = dt.date(year, 11, 1)
    offset = (3 - nov1.weekday()) % 7  # Thursday = 3
    first_thu = nov1 + dt.timedelta(days=offset)
    return first_thu + dt.timedelta(days=21)


def sunday_cycle(lit_year: int) -> str:
    return {0: "C", 1: "A", 2: "B"}[lit_year % 3]


def weekday_cycle(lit_year: int) -> str:
    return "I" if lit_year % 2 == 1 else "II"


def build_loth_volumes(lit_year: int) -> list[dict[str, str]]:
    """Build Liturgy of the Hours volume guide ranges for a liturgical year."""
    adv1 = first_sunday_of_advent(lit_year)
    bap = baptism_of_the_lord_us(lit_year)
    easter = computus_easter(lit_year)
    ash = easter - dt.timedelta(days=46)
    pentecost = easter + dt.timedelta(days=49)
    next_adv1 = first_sunday_of_advent(lit_year + 1)
    next_bap = baptism_of_the_lord_us(lit_year + 1)

    # Traditional Vol III -> Vol IV switch: Sunday nearest Aug 1 (Week 18 of Ordinary Time)
    aug1 = dt.date(lit_year, 8, 1)
    ot_switch_start = aug1 - dt.timedelta(days=(aug1.weekday() + 1) % 7)  # Sunday on or before Aug 1
    if ot_switch_start.month == 7 and ot_switch_start.day < 29:
        ot_switch_start += dt.timedelta(days=7)

    return [
        {"start": adv1.isoformat(), "end": bap.isoformat(), "season": "advent_christmas", "loth_volume": "I"},
        {"start": (bap + dt.timedelta(days=1)).isoformat(), "end": (ash - dt.timedelta(days=1)).isoformat(), "season": "ordinary_time", "loth_volume": "III"},
        {"start": ash.isoformat(), "end": pentecost.isoformat(), "season": "lent_easter", "loth_volume": "II"},
        {"start": (pentecost + dt.timedelta(days=1)).isoformat(), "end": (ot_switch_start - dt.timedelta(days=1)).isoformat(), "season": "ordinary_time", "loth_volume": "III"},
        {"start": ot_switch_start.isoformat(), "end": (next_adv1 - dt.timedelta(days=1)).isoformat(), "season": "ordinary_time", "loth_volume": "IV"},
        {"start": next_adv1.isoformat(), "end": next_bap.isoformat(), "season": "advent_christmas", "loth_volume": "I"},
    ]


def loth_volume_for_date(d: dt.date, ranges: list[dict[str, str]]) -> str | None:
    for r in ranges:
        if dt.date.fromisoformat(r["start"]) <= d <= dt.date.fromisoformat(r["end"]):
            return r["loth_volume"]
    return None


# ── Fixed General Roman & US Proper Calendar Sanctoral Entries ──
# Tuple format: (title, rank, color, is_us_proper, notes_list)
FIXED_SANCTORAL: dict[tuple[int, int], list[tuple[str, str, str, bool, list[str]]]] = {
    # January
    (1, 2): [("Saints Basil the Great and Gregory Nazianzen, Bishops and Doctors of the Church", "memorial", "white", False, [])],
    (1, 3): [("The Most Holy Name of Jesus", "optional_memorial", "white", False, [])],
    (1, 4): [("Saint Elizabeth Ann Seton, Religious", "memorial", "white", True, ["USA Proper Calendar"])],
    (1, 5): [("Saint John Neumann, Bishop", "memorial", "white", True, ["USA Proper Calendar"])],
    (1, 6): [("Saint André Bessette, Religious", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (1, 7): [("Saint Raymond of Penyafort, Priest", "optional_memorial", "white", False, [])],
    (1, 13): [("Saint Hilary, Bishop and Doctor of the Church", "optional_memorial", "white", False, [])],
    (1, 17): [("Saint Anthony, Abbot", "memorial", "white", False, [])],
    (1, 20): [("Saint Fabian, Pope and Martyr; Saint Sebastian, Martyr", "optional_memorial", "red", False, [])],
    (1, 21): [("Saint Agnes, Virgin and Martyr", "memorial", "red", False, [])],
    (1, 22): [("Day of Prayer for the Legal Protection of Unborn Children", "weekday", "white", True, ["USA Proper Calendar", "Violet may also be used"])],
    (1, 23): [("Saint Vincent, Deacon and Martyr; Saint Marianne Cope, Virgin", "optional_memorial", "red", True, ["USA Proper Calendar"])],
    (1, 24): [("Saint Francis de Sales, Bishop and Doctor of the Church", "memorial", "white", False, [])],
    (1, 25): [("The Conversion of Saint Paul the Apostle", "feast", "white", False, [])],
    (1, 26): [("Saints Timothy and Titus, Bishops", "memorial", "white", False, [])],
    (1, 27): [("Saint Angela Merici, Virgin", "optional_memorial", "white", False, [])],
    (1, 28): [("Saint Thomas Aquinas, Priest and Doctor of the Church", "memorial", "white", False, [])],
    (1, 31): [("Saint John Bosco, Priest", "memorial", "white", False, [])],
    # February
    (2, 2): [("The Presentation of the Lord", "feast", "white", False, [])],
    (2, 3): [("Saint Blaise, Bishop and Martyr; Saint Ansgar, Bishop", "optional_memorial", "red", False, [])],
    (2, 5): [("Saint Agatha, Virgin and Martyr", "memorial", "red", False, [])],
    (2, 6): [("Saint Paul Miki and Companions, Martyrs", "memorial", "red", False, [])],
    (2, 8): [("Saint Jerome Emiliani; Saint Josephine Bakhita, Virgin", "optional_memorial", "white", False, [])],
    (2, 10): [("Saint Scholastica, Virgin", "memorial", "white", False, [])],
    (2, 11): [("Our Lady of Lourdes", "optional_memorial", "white", False, [])],
    (2, 14): [("Saints Cyril, Monk, and Methodius, Bishop", "memorial", "white", False, [])],
    (2, 17): [("The Seven Holy Founders of the Servite Order", "optional_memorial", "white", False, [])],
    (2, 21): [("Saint Peter Damian, Bishop and Doctor of the Church", "optional_memorial", "white", False, [])],
    (2, 22): [("The Chair of Saint Peter the Apostle", "feast", "white", False, [])],
    (2, 23): [("Saint Polycarp, Bishop and Martyr", "memorial", "red", False, [])],
    (2, 27): [("Saint Gregory of Narek, Abbot and Doctor of the Church", "optional_memorial", "white", False, [])],
    # March
    (3, 3): [("Saint Katharine Drexel, Virgin", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (3, 4): [("Saint Casimir", "optional_memorial", "white", False, [])],
    (3, 7): [("Saints Perpetua and Felicity, Martyrs", "memorial", "red", False, [])],
    (3, 8): [("Saint John of God, Religious", "optional_memorial", "white", False, [])],
    (3, 9): [("Saint Frances of Rome, Religious", "optional_memorial", "white", False, [])],
    (3, 17): [("Saint Patrick, Bishop", "optional_memorial", "white", False, [])],
    (3, 18): [("Saint Cyril of Jerusalem, Bishop and Doctor of the Church", "optional_memorial", "white", False, [])],
    (3, 19): [("SAINT JOSEPH, SPOUSE OF THE BLESSED VIRGIN MARY", "solemnity", "white", False, [])],
    (3, 23): [("Saint Turibius of Mogrovejo, Bishop", "optional_memorial", "white", False, [])],
    (3, 25): [("THE ANNUNCIATION OF THE LORD", "solemnity", "white", False, [])],
    # April
    (4, 2): [("Saint Francis of Paola, Hermit", "optional_memorial", "white", False, [])],
    (4, 4): [("Saint Isidore, Bishop and Doctor of the Church", "optional_memorial", "white", False, [])],
    (4, 5): [("Saint Vincent Ferrer, Priest", "optional_memorial", "white", False, [])],
    (4, 7): [("Saint John Baptist de la Salle, Priest", "memorial", "white", False, [])],
    (4, 11): [("Saint Stanislaus, Bishop and Martyr", "memorial", "red", False, [])],
    (4, 13): [("Saint Martin I, Pope and Martyr", "optional_memorial", "red", False, [])],
    (4, 21): [("Saint Anselm, Bishop and Doctor of the Church", "optional_memorial", "white", False, [])],
    (4, 23): [("Saint George, Martyr; Saint Adalbert, Bishop and Martyr", "optional_memorial", "red", False, [])],
    (4, 24): [("Saint Fidelis of Sigmaringen, Priest and Martyr", "optional_memorial", "red", False, [])],
    (4, 25): [("Saint Mark, Evangelist", "feast", "red", False, [])],
    (4, 28): [("Saint Peter Chanel, Priest and Martyr; Saint Louis Grignion de Montfort, Priest", "optional_memorial", "red", False, [])],
    (4, 29): [("Saint Catherine of Siena, Virgin and Doctor of the Church", "memorial", "white", False, [])],
    (4, 30): [("Saint Pius V, Pope", "optional_memorial", "white", False, [])],
    # May
    (5, 1): [("Saint Joseph the Worker", "optional_memorial", "white", False, [])],
    (5, 2): [("Saint Athanasius, Bishop and Doctor of the Church", "memorial", "white", False, [])],
    (5, 3): [("Saints Philip and James, Apostles", "feast", "red", False, [])],
    (5, 10): [("Saint John of Ávila, Priest and Doctor of the Church; USA: Saint Damien de Veuster, Priest", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (5, 12): [("Saints Nereus and Achilleus, Martyrs; Saint Pancras, Martyr", "optional_memorial", "red", False, [])],
    (5, 13): [("Our Lady of Fatima", "optional_memorial", "white", False, [])],
    (5, 14): [("Saint Matthias, Apostle", "feast", "red", False, [])],
    (5, 15): [("Saint Isidore, Farmer", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (5, 18): [("Saint John I, Pope and Martyr", "optional_memorial", "red", False, [])],
    (5, 20): [("Saint Bernardine of Siena, Priest", "optional_memorial", "white", False, [])],
    (5, 21): [("Saint Christopher Magallanes, Priest, and Companions, Martyrs", "optional_memorial", "red", False, [])],
    (5, 22): [("Saint Rita of Cascia, Religious", "optional_memorial", "white", False, [])],
    (5, 25): [("Saint Bede the Venerable, Priest and Doctor of the Church; Saint Gregory VII, Pope; Saint Mary Magdalene de’ Pazzi, Virgin", "optional_memorial", "white", False, [])],
    (5, 26): [("Saint Philip Neri, Priest", "memorial", "white", False, [])],
    (5, 27): [("Saint Augustine of Canterbury, Bishop", "optional_memorial", "white", False, [])],
    (5, 29): [("Saint Paul VI, Pope", "optional_memorial", "white", False, [])],
    (5, 31): [("The Visitation of the Blessed Virgin Mary", "feast", "white", False, [])],
    # June
    (6, 1): [("Saint Justin, Martyr", "memorial", "red", False, [])],
    (6, 2): [("Saints Marcellinus and Peter, Martyrs", "optional_memorial", "red", False, [])],
    (6, 3): [("Saint Charles Lwanga and Companions, Martyrs", "memorial", "red", False, [])],
    (6, 5): [("Saint Boniface, Bishop and Martyr", "memorial", "red", False, [])],
    (6, 6): [("Saint Norbert, Bishop", "optional_memorial", "white", False, [])],
    (6, 9): [("Saint Ephrem, Deacon and Doctor of the Church", "optional_memorial", "white", False, [])],
    (6, 11): [("Saint Barnabas, Apostle", "memorial", "red", False, [])],
    (6, 13): [("Saint Anthony of Padua, Priest and Doctor of the Church", "memorial", "white", False, [])],
    (6, 19): [("Saint Romuald, Abbot", "optional_memorial", "white", False, [])],
    (6, 21): [("Saint Aloysius Gonzaga, Religious", "memorial", "white", False, [])],
    (6, 22): [("Saint Paulinus of Nola, Bishop; Saints John Fisher, Bishop, and Thomas More, Martyrs", "optional_memorial", "red", False, [])],
    (6, 24): [("THE NATIVITY OF SAINT JOHN THE BAPTIST", "solemnity", "white", False, [])],
    (6, 27): [("Saint Cyril of Alexandria, Bishop and Doctor of the Church", "optional_memorial", "white", False, [])],
    (6, 28): [("Saint Irenaeus, Bishop, Martyr, and Doctor of the Church", "memorial", "red", False, [])],
    (6, 29): [("SAINTS PETER AND PAUL, APOSTLES", "solemnity", "red", False, [])],
    (6, 30): [("The First Martyrs of the Holy Roman Church", "optional_memorial", "red", False, [])],
    # July
    (7, 1): [("Saint Junípero Serra, Priest", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (7, 3): [("Saint Thomas, Apostle", "feast", "red", False, [])],
    (7, 4): [("Independence Day", "optional_memorial", "white", True, ["USA Proper Calendar", "Optional proper Mass for the nation"])],
    (7, 5): [("Saint Anthony Zaccaria, Priest; Saint Elizabeth of Portugal", "optional_memorial", "white", False, [])],
    (7, 6): [("Saint Maria Goretti, Virgin and Martyr", "optional_memorial", "red", False, [])],
    (7, 9): [("Saint Augustine Zhao Rong, Priest, and Companions, Martyrs", "optional_memorial", "red", False, [])],
    (7, 11): [("Saint Benedict, Abbot", "memorial", "white", False, [])],
    (7, 13): [("Saint Henry", "optional_memorial", "white", False, [])],
    (7, 14): [("Saint Kateri Tekakwitha, Virgin", "memorial", "white", True, ["USA Proper Calendar"])],
    (7, 15): [("Saint Bonaventure, Bishop and Doctor of the Church", "memorial", "white", False, [])],
    (7, 16): [("Our Lady of Mount Carmel", "optional_memorial", "white", False, [])],
    (7, 18): [("Saint Camillus de Lellis, Priest", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (7, 20): [("Saint Apollinaris, Bishop and Martyr", "optional_memorial", "red", False, [])],
    (7, 21): [("Saint Lawrence of Brindisi, Priest and Doctor of the Church", "optional_memorial", "white", False, [])],
    (7, 22): [("Saint Mary Magdalene", "feast", "white", False, [])],
    (7, 23): [("Saint Bridget, Religious", "optional_memorial", "white", False, [])],
    (7, 24): [("Saint Sharbel Makhlūf, Priest", "optional_memorial", "white", False, [])],
    (7, 25): [("Saint James, Apostle", "feast", "red", False, [])],
    (7, 26): [("Saints Joachim and Anne, Parents of the Blessed Virgin Mary", "memorial", "white", False, [])],
    (7, 29): [("Saints Martha, Mary and Lazarus", "memorial", "white", False, [])],
    (7, 30): [("Saint Peter Chrysologus, Bishop and Doctor of the Church", "optional_memorial", "white", False, [])],
    (7, 31): [("Saint Ignatius of Loyola, Priest", "memorial", "white", False, [])],
    # August
    (8, 1): [("Saint Alphonsus Liguori, Bishop and Doctor of the Church", "memorial", "white", False, [])],
    (8, 2): [("Saint Eusebius of Vercelli, Bishop; Saint Peter Julian Eymard, Priest", "optional_memorial", "white", False, [])],
    (8, 4): [("Saint John Vianney, Priest", "memorial", "white", False, [])],
    (8, 5): [("The Dedication of the Basilica of Saint Mary Major", "optional_memorial", "white", False, [])],
    (8, 6): [("The Transfiguration of the Lord", "feast", "white", False, [])],
    (8, 7): [("Saint Sixtus II, Pope, and Companions, Martyrs; Saint Cajetan, Priest", "optional_memorial", "red", False, [])],
    (8, 8): [("Saint Dominic, Priest", "memorial", "white", False, [])],
    (8, 9): [("Saint Teresa Benedicta of the Cross, Virgin and Martyr", "optional_memorial", "red", False, [])],
    (8, 10): [("Saint Lawrence, Deacon and Martyr", "feast", "red", False, [])],
    (8, 11): [("Saint Clare, Virgin", "memorial", "white", False, [])],
    (8, 12): [("Saint Jane Frances de Chantal, Religious", "optional_memorial", "white", False, [])],
    (8, 13): [("Saints Pontian, Pope, and Hippolytus, Priest, Martyrs", "optional_memorial", "red", False, [])],
    (8, 14): [("Saint Maximilian Kolbe, Priest and Martyr", "memorial", "red", False, [])],
    (8, 15): [("THE ASSUMPTION OF THE BLESSED VIRGIN MARY", "solemnity", "white", False, ["Holy Day of Obligation"])],
    (8, 16): [("Saint Stephen of Hungary", "optional_memorial", "white", False, [])],
    (8, 19): [("Saint John Eudes, Priest", "optional_memorial", "white", False, [])],
    (8, 20): [("Saint Bernard, Abbot and Doctor of the Church", "memorial", "white", False, [])],
    (8, 21): [("Saint Pius X, Pope", "memorial", "white", False, [])],
    (8, 22): [("The Queenship of the Blessed Virgin Mary", "memorial", "white", False, [])],
    (8, 23): [("Saint Rose of Lima, Virgin", "optional_memorial", "white", False, [])],
    (8, 24): [("Saint Bartholomew, Apostle", "feast", "red", False, [])],
    (8, 25): [("Saint Louis; Saint Joseph Calasanz, Priest", "optional_memorial", "white", False, [])],
    (8, 27): [("Saint Monica", "memorial", "white", False, [])],
    (8, 28): [("Saint Augustine, Bishop and Doctor of the Church", "memorial", "white", False, [])],
    (8, 29): [("The Passion of Saint John the Baptist", "memorial", "red", False, [])],
    # September
    (9, 3): [("Saint Gregory the Great, Pope and Doctor of the Church", "memorial", "white", False, [])],
    (9, 8): [("The Nativity of the Blessed Virgin Mary", "feast", "white", False, [])],
    (9, 9): [("Saint Peter Claver, Priest", "memorial", "white", True, ["USA Proper Calendar"])],
    (9, 12): [("The Most Holy Name of Mary", "optional_memorial", "white", False, [])],
    (9, 13): [("Saint John Chrysostom, Bishop and Doctor of the Church", "memorial", "white", False, [])],
    (9, 14): [("The Exaltation of the Holy Cross", "feast", "red", False, [])],
    (9, 15): [("Our Lady of Sorrows", "memorial", "white", False, [])],
    (9, 16): [("Saints Cornelius, Pope, and Cyprian, Bishop, Martyrs", "memorial", "red", False, [])],
    (9, 17): [("Saint Robert Bellarmine, Bishop and Doctor of the Church; Saint Hildegard of Bingen, Virgin and Doctor of the Church", "optional_memorial", "white", False, [])],
    (9, 19): [("Saint Januarius, Bishop and Martyr", "optional_memorial", "red", False, [])],
    (9, 20): [("Saints Andrew Kim Tae-gŏn, Priest, and Paul Chŏng Ha-sang, and Companions, Martyrs", "memorial", "red", False, [])],
    (9, 21): [("Saint Matthew, Apostle and Evangelist", "feast", "red", False, [])],
    (9, 23): [("Saint Pius of Pietrelcina, Priest", "memorial", "white", False, [])],
    (9, 26): [("Saints Cosmas and Damian, Martyrs", "optional_memorial", "red", False, [])],
    (9, 27): [("Saint Vincent de Paul, Priest", "memorial", "white", False, [])],
    (9, 28): [("Saint Wenceslaus, Martyr; Saint Lawrence Ruiz and Companions, Martyrs", "optional_memorial", "red", False, [])],
    (9, 29): [("Saints Michael, Gabriel and Raphael, Archangels", "feast", "white", False, [])],
    (9, 30): [("Saint Jerome, Priest and Doctor of the Church", "memorial", "white", False, [])],
    # October
    (10, 1): [("Saint Thérèse of the Child Jesus, Virgin and Doctor of the Church", "memorial", "white", False, [])],
    (10, 2): [("The Holy Guardian Angels", "memorial", "white", False, [])],
    (10, 4): [("Saint Francis of Assisi", "memorial", "white", False, [])],
    (10, 5): [("Saint Faustina Kowalska, Virgin; USA: Blessed Francis Xavier Seelos, Priest", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (10, 6): [("Saint Bruno, Priest; USA: Blessed Marie Rose Durocher, Virgin", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (10, 7): [("Our Lady of the Rosary", "memorial", "white", False, [])],
    (10, 9): [("Saint Denis, Bishop, and Companions, Martyrs; Saint John Leonardi, Priest", "optional_memorial", "red", False, [])],
    (10, 11): [("Saint John XXIII, Pope", "optional_memorial", "white", False, [])],
    (10, 14): [("Saint Callistus I, Pope and Martyr", "optional_memorial", "red", False, [])],
    (10, 15): [("Saint Teresa of Jesus, Virgin and Doctor of the Church", "memorial", "white", False, [])],
    (10, 16): [("Saint Hedwig, Religious; Saint Margaret Mary Alacoque, Virgin", "optional_memorial", "white", False, [])],
    (10, 17): [("Saint Ignatius of Antioch, Bishop and Martyr", "memorial", "red", False, [])],
    (10, 18): [("Saint Luke, Evangelist", "feast", "red", False, [])],
    (10, 19): [("Saints John de Brébeuf and Isaac Jogues, Priests, and Companions, Martyrs", "memorial", "red", True, ["USA Proper Calendar"])],
    (10, 20): [("Saint Paul of the Cross, Priest", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (10, 22): [("Saint John Paul II, Pope", "optional_memorial", "white", False, [])],
    (10, 23): [("Saint John of Capistrano, Priest", "optional_memorial", "white", False, [])],
    (10, 24): [("Saint Anthony Mary Claret, Bishop", "optional_memorial", "white", False, [])],
    (10, 28): [("Saints Simon and Jude, Apostles", "feast", "red", False, [])],
    # November
    (11, 1): [("ALL SAINTS", "solemnity", "white", False, ["Holy Day of Obligation"])],
    (11, 2): [("The Commemoration of All the Faithful Departed (All Souls’ Day)", "feast", "violet", False, ["Violet, black, or white may be used"])],
    (11, 3): [("Saint Martin de Porres, Religious", "optional_memorial", "white", False, [])],
    (11, 4): [("Saint Charles Borromeo, Bishop", "memorial", "white", False, [])],
    (11, 9): [("The Dedication of the Lateran Basilica", "feast", "white", False, [])],
    (11, 10): [("Saint Leo the Great, Pope and Doctor of the Church", "memorial", "white", False, [])],
    (11, 11): [("Saint Martin of Tours, Bishop", "memorial", "white", False, [])],
    (11, 12): [("Saint Josaphat, Bishop and Martyr", "memorial", "red", False, [])],
    (11, 13): [("Saint Frances Xavier Cabrini, Virgin", "memorial", "white", True, ["USA Proper Calendar"])],
    (11, 15): [("Saint Albert the Great, Bishop and Doctor of the Church", "optional_memorial", "white", False, [])],
    (11, 16): [("Saint Margaret of Scotland; Saint Gertrude, Virgin", "optional_memorial", "white", False, [])],
    (11, 17): [("Saint Elizabeth of Hungary, Religious", "memorial", "white", False, [])],
    (11, 18): [("The Dedication of the Basilicas of Saints Peter and Paul, Apostles; USA: Saint Rose Philippine Duchesne, Virgin", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (11, 21): [("The Presentation of the Blessed Virgin Mary", "memorial", "white", False, [])],
    (11, 22): [("Saint Cecilia, Virgin and Martyr", "memorial", "red", False, [])],
    (11, 23): [("Saint Clement I, Pope and Martyr; Saint Columban, Abbot; USA: Blessed Miguel Agustín Pro, Priest and Martyr", "optional_memorial", "red", True, ["USA Proper Calendar"])],
    (11, 24): [("Saint Andrew Dũng-Lạc, Priest, and Companions, Martyrs", "memorial", "red", False, [])],
    (11, 25): [("Saint Catherine of Alexandria, Virgin and Martyr", "optional_memorial", "red", False, [])],
    (11, 30): [("Saint Andrew, Apostle", "feast", "red", False, [])],
    # December
    (12, 3): [("Saint Francis Xavier, Priest", "memorial", "white", False, [])],
    (12, 4): [("Saint John Damascene, Priest and Doctor of the Church", "optional_memorial", "white", False, [])],
    (12, 6): [("Saint Nicholas, Bishop", "optional_memorial", "white", False, [])],
    (12, 7): [("Saint Ambrose, Bishop and Doctor of the Church", "memorial", "white", False, [])],
    (12, 8): [("THE IMMACULATE CONCEPTION OF THE BLESSED VIRGIN MARY", "solemnity", "white", True, ["Holy Day of Obligation", "Patronal Feastday of the United States of America"])],
    (12, 9): [("Saint Juan Diego Cuauhtlatoatzin", "optional_memorial", "white", True, ["USA Proper Calendar"])],
    (12, 10): [("Our Lady of Loreto", "optional_memorial", "white", False, [])],
    (12, 11): [("Saint Damasus I, Pope", "optional_memorial", "white", False, [])],
    (12, 12): [("Our Lady of Guadalupe", "feast", "white", True, ["USA Proper Calendar"])],
    (12, 13): [("Saint Lucy, Virgin and Martyr", "memorial", "red", False, [])],
    (12, 14): [("Saint John of the Cross, Priest and Doctor of the Church", "memorial", "white", False, [])],
    (12, 21): [("Saint Peter Canisius, Priest and Doctor of the Church", "optional_memorial", "white", False, [])],
    (12, 23): [("Saint John of Kanty, Priest", "optional_memorial", "white", False, [])],
    (12, 26): [("Saint Stephen, The First Martyr", "feast", "red", False, [])],
    (12, 27): [("Saint John, Apostle and Evangelist", "feast", "white", False, [])],
    (12, 28): [("The Holy Innocents, Martyrs", "feast", "red", False, [])],
    (12, 29): [("Saint Thomas Becket, Bishop and Martyr", "optional_memorial", "red", False, [])],
    (12, 31): [("Saint Sylvester I, Pope", "optional_memorial", "white", False, [])],
}


def compute_year_anchors(lit_year: int) -> dict[str, Any]:
    adv1 = first_sunday_of_advent(lit_year)
    xmas = dt.date(lit_year - 1, 12, 25)
    epi = epiphany_us(lit_year)
    bap = baptism_of_the_lord_us(lit_year)
    easter = computus_easter(lit_year)
    ash = easter - dt.timedelta(days=46)
    palm = easter - dt.timedelta(days=7)
    hthu = easter - dt.timedelta(days=3)
    gfri = easter - dt.timedelta(days=2)
    hsat = easter - dt.timedelta(days=1)
    divine_mercy = easter + dt.timedelta(days=7)
    asc_thu = easter + dt.timedelta(days=39)
    asc_sun = easter + dt.timedelta(days=42)
    pentecost = easter + dt.timedelta(days=49)
    trinity = easter + dt.timedelta(days=56)
    corpus_christi = easter + dt.timedelta(days=63)
    sacred_heart = easter + dt.timedelta(days=68)
    immaculate_heart = easter + dt.timedelta(days=69)
    next_adv1 = first_sunday_of_advent(lit_year + 1)
    christ_king = next_adv1 - dt.timedelta(days=7)
    hf = holy_family(lit_year - 1)
    thx = thanksgiving_us(lit_year)

    # Calculate Ordinary Time Week after Pentecost (counts backward from Christ the King = Week 34)
    # The Sunday of Christ the King is Week 34; previous Sunday is Week 33, etc.
    post_pentecost_monday = pentecost + dt.timedelta(days=1)
    sundays_left_before_ck = (christ_king - (pentecost + dt.timedelta(days=7))).days // 7
    # Ordinary time week starting on Monday after Pentecost:
    # (If Pentecost is Sunday, the Sunday of that week would be 34 - sundays_left_before_ck - 1)
    ot_week_after_pentecost = 34 - (sundays_left_before_ck + 1)

    return {
        "adv1": adv1,
        "xmas": xmas,
        "hf": hf,
        "mary_mother_of_god": dt.date(lit_year, 1, 1),
        "epi": epi,
        "bap": bap,
        "ash": ash,
        "palm": palm,
        "hthu": hthu,
        "gfri": gfri,
        "hsat": hsat,
        "easter": easter,
        "divine_mercy": divine_mercy,
        "asc_thu": asc_thu,
        "asc_sun": asc_sun,
        "pentecost": pentecost,
        "mary_mother_of_church": pentecost + dt.timedelta(days=1),
        "trinity": trinity,
        "corpus_christi": corpus_christi,
        "sacred_heart": sacred_heart,
        "immaculate_heart": immaculate_heart,
        "christ_king": christ_king,
        "next_adv1": next_adv1,
        "thx": thx,
        "ot_week_after_pentecost": ot_week_after_pentecost,
        "st_joseph_date": _transfer_solemnity(dt.date(lit_year, 3, 19), palm, divine_mercy),
        "annunciation_date": _transfer_solemnity(dt.date(lit_year, 3, 25), palm, divine_mercy),
    }


def _transfer_solemnity(d: dt.date, palm: dt.date, divine_mercy: dt.date) -> dt.date:
    """Apply Roman Calendar transfer rules for St. Joseph / Annunciation."""
    # If during Holy Week or Octave of Easter -> Monday after Divine Mercy Sunday
    if palm <= d <= divine_mercy:
        return divine_mercy + dt.timedelta(days=1)
    # If on a Sunday of Lent -> following Monday
    if d.weekday() == 6:
        return d + dt.timedelta(days=1)
    return d


def build_event_for_date(
    d: dt.date,
    lit_year: int,
    a: dict[str, Any],
    loth_ranges: list[dict[str, str]],
    existing_readings: dict[str, dict[str, Any]],
) -> dict[str, Any]:
    dow_name = d.strftime("%A")
    is_sun = d.weekday() == 6
    notes: list[str] = []
    us_proper = False
    holy_day = False
    optional_memorial: str | None = None
    season_week: int | None = None

    # ── 1. Determine liturgical season, base title, rank, color ──
    if a["adv1"] <= d < a["xmas"]:
        season = "advent"
        week = (d - a["adv1"]).days // 7 + 1
        season_week = week
        color = "violet"
        if is_sun:
            title = f"{ORDINAL_UPPER[week]} SUNDAY OF ADVENT"
            rank = "solemnity"
            if week == 3:
                color = "rose"
                notes.append("Gaudete Sunday (violet may also be used)")
        elif d.month == 12 and d.day >= 17:
            title = f"Advent Weekday (December {d.day})"
            rank = "weekday"
        else:
            title = "Advent Weekday"
            rank = "weekday"

    elif a["xmas"] <= d <= a["bap"]:
        season = "christmas"
        color = "white"
        rank = "weekday"
        if d == a["xmas"]:
            title = "THE NATIVITY OF THE LORD (Christmas)"
            rank = "solemnity"
            holy_day = True
            notes.append("Holy Day of Obligation")
        elif d == a["mary_mother_of_god"]:
            title = "SOLEMNITY OF MARY, THE HOLY MOTHER OF GOD"
            rank = "solemnity"
            if d.weekday() in (5, 0):  # Saturday or Monday -> obligation abrogated in the US
                holy_day = False
                notes.append("Obligation to attend Mass abrogated in the United States")
            else:
                holy_day = True
                notes.append("Holy Day of Obligation")
        elif d == a["hf"]:
            title = "THE HOLY FAMILY OF JESUS, MARY AND JOSEPH"
            rank = "feast"
        elif d == a["epi"]:
            title = "THE EPIPHANY OF THE LORD"
            rank = "solemnity"
            us_proper = True
            notes.append("USA Proper Calendar")
        elif d == a["bap"]:
            title = "THE BAPTISM OF THE LORD"
            rank = "feast"
        elif dt.date(a["xmas"].year, 12, 26) <= d <= dt.date(a["xmas"].year, 12, 31):
            oct_day = (d - a["xmas"]).days + 1
            title = f"{OCTAVE_WORDS[oct_day]} Day within the Octave of the Nativity of the Lord"
            rank = "weekday"
        elif d < a["epi"]:
            title = "Christmas Weekday"
            rank = "weekday"
        else:
            title = "Christmas Weekday"
            rank = "weekday"

    elif a["ash"] <= d < a["hthu"]:
        season = "lent"
        color = "violet"
        if d == a["ash"]:
            title = "Ash Wednesday"
            rank = "weekday"
            notes.append("Day of Fast and Abstinence")
        elif d < a["ash"] + dt.timedelta(days=4):
            title = f"{dow_name} after Ash Wednesday"
            rank = "weekday"
        elif d == a["palm"]:
            title = "PALM SUNDAY OF THE PASSION OF THE LORD"
            rank = "solemnity"
            color = "red"
            notes.append("Beginning of Holy Week")
        elif a["palm"] < d < a["hthu"]:
            title = f"{dow_name} of Holy Week"
            rank = "weekday"
        else:
            first_lent_sun = a["ash"] + dt.timedelta(days=4)
            week = (d - first_lent_sun).days // 7 + 1
            season_week = week
            if is_sun:
                title = f"{ORDINAL_UPPER[week]} SUNDAY OF LENT"
                rank = "solemnity"
                if week == 4:
                    color = "rose"
                    notes.append("Laetare Sunday (violet may also be used)")
            else:
                title = "Lenten Weekday"
                rank = "weekday"

    elif a["hthu"] <= d <= a["easter"]:
        season = "triduum"
        if d == a["hthu"]:
            title = "Thursday of the Lord’s Supper (Holy Thursday)"
            rank = "solemnity"
            color = "white"
            notes.append("Paschal Triduum begins with the Evening Mass of the Lord’s Supper")
        elif d == a["gfri"]:
            title = "Friday of the Passion of the Lord (Good Friday)"
            rank = "solemnity"
            color = "red"
            notes.append("Day of Fast and Abstinence")
        elif d == a["hsat"]:
            title = "Holy Saturday"
            rank = "solemnity"
            color = "violet"
            notes.append("No Mass during the day; Easter Vigil in the Holy Night (white)")
        else:
            title = "EASTER SUNDAY OF THE RESURRECTION OF THE LORD"
            rank = "solemnity"
            color = "white"

    elif a["easter"] < d <= a["pentecost"]:
        season = "easter"
        color = "white"
        if d < a["divine_mercy"]:
            title = f"{dow_name} within the Octave of Easter"
            rank = "solemnity"
        elif d == a["divine_mercy"]:
            title = "SECOND SUNDAY OF EASTER (Divine Mercy Sunday)"
            rank = "solemnity"
            season_week = 2
        elif d == a["pentecost"]:
            title = "PENTECOST SUNDAY"
            rank = "solemnity"
            color = "red"
        elif d == a["asc_sun"]:
            title = "THE ASCENSION OF THE LORD"
            rank = "solemnity"
            us_proper = True
            notes.append("USA: Transferred to Sunday in most US ecclesiastical provinces")
        else:
            week = (d - a["easter"]).days // 7 + 1
            season_week = week
            if is_sun:
                title = f"{ORDINAL_UPPER[week]} SUNDAY OF EASTER"
                rank = "solemnity"
            else:
                title = "Easter Weekday"
                rank = "weekday"
                if d == a["asc_thu"]:
                    notes.append("Ascension observed on Thursday in Boston, Hartford, New York, Omaha, and Philadelphia provinces (Holy Day of Obligation there)")

    else:
        season = "ordinary_time"
        color = "green"
        if d < a["ash"]:
            # Ordinary time before Lent: Mon after Baptism starts Week 1
            ot1_monday = a["bap"] + dt.timedelta(days=1 if a["bap"].weekday() == 6 else 0)
            week = (d - ot1_monday).days // 7 + 1
            season_week = week
            if is_sun:
                title = f"{ORDINAL_UPPER[week]} SUNDAY IN ORDINARY TIME"
                rank = "feast"
            else:
                title = "Weekday"
                rank = "weekday"
        else:
            # Ordinary time after Pentecost
            ot_start = a["pentecost"] + dt.timedelta(days=1)
            week = a["ot_week_after_pentecost"] + (d - ot_start).days // 7
            season_week = week
            if d == a["trinity"]:
                title = "THE MOST HOLY TRINITY"
                rank = "solemnity"
                color = "white"
            elif d == a["corpus_christi"]:
                title = "THE MOST HOLY BODY AND BLOOD OF CHRIST (Corpus Christi)"
                rank = "solemnity"
                color = "white"
                us_proper = True
                notes.append("USA: Transferred to the Sunday after Trinity Sunday")
            elif d == a["christ_king"]:
                title = "OUR LORD JESUS CHRIST, KING OF THE UNIVERSE"
                rank = "solemnity"
                color = "white"
            elif is_sun:
                title = f"{ORDINAL_UPPER[week]} SUNDAY IN ORDINARY TIME"
                rank = "feast"
            else:
                title = "Weekday"
                rank = "weekday"

    # ── 2. Apply movable feasts & transferred solemnities ──
    if d == a["mary_mother_of_church"]:
        title = "The Blessed Virgin Mary, Mother of the Church"
        rank = "memorial"
        color = "white"
    elif d == a["sacred_heart"]:
        title = "THE MOST SACRED HEART OF JESUS"
        rank = "solemnity"
        color = "white"
    elif d == a["immaculate_heart"]:
        title = "The Immaculate Heart of the Blessed Virgin Mary"
        rank = "memorial"
        color = "white"
    elif d == a["st_joseph_date"]:
        title = "SAINT JOSEPH, SPOUSE OF THE BLESSED VIRGIN MARY"
        rank = "solemnity"
        color = "white"
        if d != dt.date(lit_year, 3, 19):
            notes.append("Transferred from March 19")
    elif d == a["annunciation_date"]:
        title = "THE ANNUNCIATION OF THE LORD"
        rank = "solemnity"
        color = "white"
        if d != dt.date(lit_year, 3, 25):
            notes.append("Transferred from March 25")

    # ── 3. Apply fixed sanctoral calendar (respecting precedence) ──
    key = (d.month, d.day)
    sanctoral_list = FIXED_SANCTORAL.get(key, [])

    # Skip St. Joseph/Annunciation on their original date if transferred
    if sanctoral_list:
        s_title, s_rank, s_color, s_us, s_notes = sanctoral_list[0]
        skip_transferred = (
            (key == (3, 19) and a["st_joseph_date"] != d)
            or (key == (3, 25) and a["annunciation_date"] != d)
        )
        if not skip_transferred:
            # Determine if sanctoral entry supersedes the temporal day
            # In Lent, Triduum, Easter Octave, Advent Sundays, Ash Wednesday:
            # Only solemnities (handled above) or special weekdays override.
            in_privileged_weekday = (
                season == "triduum"
                or (season == "easter" and d < a["divine_mercy"])
                or d == a["ash"]
                or (season == "lent" and d >= a["palm"])
                or (season == "advent" and d.month == 12 and d.day >= 17)
                or (season == "christmas" and dt.date(a["xmas"].year, 12, 26) <= d <= dt.date(a["xmas"].year, 12, 31))
            )

            # On Christmas Octave days (Dec 26–28), Feast of St. Stephen / John / Holy Innocents supersede
            is_xmas_octave_feast = key in ((12, 26), (12, 27), (12, 28)) and d != a["hf"]

            if key == (12, 8) and d.weekday() == 6:
                # Immaculate Conception on Sunday in Advent is transferred to Monday Dec 9 (handled as note)
                notes.append("Immaculate Conception transferred to Monday, December 9")
            elif key == (12, 12) and is_sun:
                # Our Lady of Guadalupe falls on 3rd Sunday of Advent (e.g., 2027-12-12) -> Sunday takes precedence
                notes.append("USA: Our Lady of Guadalupe (Feast) superseded by Third Sunday of Advent")
            elif s_rank == "solemnity" and not (season == "triduum" or d == a["easter"]):
                title = s_title
                rank = "solemnity"
                color = s_color
                us_proper = us_proper or s_us
                for n in s_notes:
                    if n not in notes:
                        notes.append(n)
                if "Holy Day of Obligation" in s_notes:
                    holy_day = True
            elif is_xmas_octave_feast:
                title = s_title
                rank = s_rank
                color = s_color
                us_proper = us_proper or s_us
                for n in s_notes:
                    if n not in notes:
                        notes.append(n)
            elif not is_sun and not in_privileged_weekday:
                if s_rank in ("feast", "memorial"):
                    # In Lent, obligatory memorials are treated as optional memorials (commemoration only)
                    if season == "lent" and s_rank == "memorial":
                        optional_memorial = s_title
                        rank = "optional_memorial"
                        us_proper = us_proper or s_us
                        for n in s_notes:
                            if n not in notes:
                                notes.append(n)
                    else:
                        title = s_title
                        rank = s_rank
                        color = s_color
                        us_proper = us_proper or s_us
                        for n in s_notes:
                            if n not in notes:
                                notes.append(n)
                elif s_rank == "optional_memorial":
                    optional_memorial = s_title
                    rank = "optional_memorial"
                    us_proper = us_proper or s_us
                    for n in s_notes:
                        if n not in notes:
                            notes.append(n)
                elif s_rank == "weekday" and s_us:
                    # Jan 22: Day of Prayer for the Legal Protection of Unborn Children
                    title = s_title
                    color = s_color
                    us_proper = True
                    for n in s_notes:
                        if n not in notes:
                            notes.append(n)
            elif key == (1, 22) and is_sun:
                notes.append("USA: Day of Prayer for the Legal Protection of Unborn Children observed on Monday, Jan 23")

    # Thanksgiving note (US)
    if d == a["thx"]:
        notes.append("USA: Thanksgiving Day (optional proper Mass)")

    date_str = d.isoformat()
    readings = existing_readings.get(date_str) or {"citations": None, "lectionary_numbers": None}

    metadata: dict[str, Any] = {
        "loth_volume": loth_volume_for_date(d, loth_ranges),
        "holy_day_of_obligation": holy_day,
        "us_proper_calendar": us_proper,
        "rank_priority": RANK_PRIORITY[rank],
        "sunday_cycle": sunday_cycle(lit_year),
        "weekday_cycle": weekday_cycle(lit_year),
    }
    if season_week is not None:
        metadata["season_week"] = season_week
    if optional_memorial:
        metadata["optional_memorial"] = optional_memorial

    return {
        "date": date_str,
        "title": title,
        "rank": rank,
        "color": color,
        "color_hex": COLOR_HEX[color],
        "season": season,
        "year": lit_year,
        "readings": readings,
        "notes": notes or None,
        "metadata": metadata,
    }


def load_existing_readings(path: str) -> dict[str, dict[str, Any]]:
    """Load existing valid readings keyed by ISO date (deduplicating by highest priority)."""
    if not os.path.exists(path):
        return {}
    with open(path, encoding="utf-8") as f:
        rows = json.load(f)
    out: dict[str, dict[str, Any]] = {}
    for row in rows:
        d = row.get("date")
        r = row.get("readings")
        if d and isinstance(r, dict) and r.get("citations"):
            if d not in out:
                out[d] = r
    return out


def generate_range(lit_year: int, start: dt.date, end: dt.date, existing_readings: dict[str, dict[str, Any]]) -> list[dict[str, Any]]:
    anchors = compute_year_anchors(lit_year)
    loth_ranges = build_loth_volumes(lit_year)
    events: list[dict[str, Any]] = []
    cur = start
    while cur <= end:
        events.append(build_event_for_date(cur, lit_year, anchors, loth_ranges, existing_readings))
        cur += dt.timedelta(days=1)
    return events


def main() -> None:
    repo_root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    data_dir = os.path.join(repo_root, "laravel", "database", "seeders", "data")
    os.makedirs(data_dir, exist_ok=True)

    # Preserve existing verified readings from previous 2027 JSON
    existing_2027_readings = load_existing_readings(os.path.join(data_dir, "liturgical_2027.json"))

    # 1. Full Liturgical Year 2027 (2026-11-29 through 2027-11-27)
    adv1_2027 = first_sunday_of_advent(2027)
    end_2027 = first_sunday_of_advent(2028) - dt.timedelta(days=1)
    events_2027 = generate_range(2027, adv1_2027, end_2027, existing_2027_readings)

    path_2027 = os.path.join(data_dir, "liturgical_2027.json")
    with open(path_2027, "w", encoding="utf-8") as f:
        json.dump(events_2027, f, indent=2, ensure_ascii=False)

    loth_2027 = {"liturgical_year": 2027, "ranges": build_loth_volumes(2027)}
    with open(os.path.join(data_dir, "loth_volumes_2027.json"), "w", encoding="utf-8") as f:
        json.dump(loth_2027, f, indent=2, ensure_ascii=False)

    # 2. Liturgical Year 2028 through Octave of Easter (2027-11-28 through 2028-04-23)
    adv1_2028 = first_sunday_of_advent(2028)
    easter_2028 = computus_easter(2028)
    octave_end_2028 = easter_2028 + dt.timedelta(days=7)  # Divine Mercy Sunday
    events_2028 = generate_range(2028, adv1_2028, octave_end_2028, {})

    path_2028 = os.path.join(data_dir, "liturgical_2028.json")
    with open(path_2028, "w", encoding="utf-8") as f:
        json.dump(events_2028, f, indent=2, ensure_ascii=False)

    loth_2028 = {"liturgical_year": 2028, "ranges": build_loth_volumes(2028)}
    with open(os.path.join(data_dir, "loth_volumes_2028.json"), "w", encoding="utf-8") as f:
        json.dump(loth_2028, f, indent=2, ensure_ascii=False)

    print(f"Generated {len(events_2027)} days for liturgical year 2027: {events_2027[0]['date']} -> {events_2027[-1]['date']}")
    print(f"Generated {len(events_2028)} days for liturgical year 2028 (thru Easter Octave): {events_2028[0]['date']} -> {events_2028[-1]['date']}")
    print(f"Easter 2027: {computus_easter(2027)} | Easter 2028: {easter_2028} | Octave ends: {octave_end_2028}")


if __name__ == "__main__":
    main()
