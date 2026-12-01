const roleCue =
    /\b(?:engineer|developer|intern(?:ship)?|analyst|coordinator|specialist|manager|associate|assistant|consultant|lead|designer|tester|officer|technician|volunteer|architect|administrator|representative|owner|trainee|teacher|instructor|researcher|director|supervisor|writer|accountant|nurse)\b/i;
const officeCue =
    /\b(?:city|metro|region|barangay|street|avenue|building|blvd|province|remote|hybrid|philippines|district)\b/i;
const roleLabel = /^(?:position|job title|role)\s*:\s*/i;
const companyLabel = /^(?:company|employer|organization)\s*:\s*/i;
const addressLabel =
    /^(?:company address|office address|address|location)\s*:\s*/i;
const bullet = /^(?:[-*+•▪]|\d+[.)])(?:\s|$)/u;
const monthNames = [
    'jan',
    'feb',
    'mar',
    'apr',
    'may',
    'jun',
    'jul',
    'aug',
    'sep',
    'oct',
    'nov',
    'dec',
];
const month =
    '(?:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)';
const date = '(?:' + month + '\\.?\\s+\\d{4}|\\d{4}(?:-(?:0[1-9]|1[0-2]))?)';
const period = new RegExp(
    '(?:^|[\\s|·–—])(' +
        date +
        ')\\s*(?:[-–—−]|\\bto\\b)\\s*(' +
        date +
        '|present|current|now)\\s*\\)?$',
    'i',
);

function plain(line: string) {
    return line
        .trim()
        .replace(/^#{1,6}\s+/, '')
        .replace(/\*\*|__/g, '')
        .replace(/^([*_])(.+)\1$/, '$2')
        .trim();
}

function dateToken(value: string) {
    if (/^\d{4}-(?:0[1-9]|1[0-2])$/.test(value)) return value;
    const match = value.match(/^([a-z]+)\.?\s+(\d{4})$/i);
    if (!match) return null;
    const i = monthNames.indexOf(match[1].slice(0, 3).toLowerCase());
    return i < 0 ? null : match[2] + '-' + String(i + 1).padStart(2, '0');
}

function splitPeriod(line: string) {
    const match = line.match(period);
    if (!match) return { heading: line, dates: null };
    const start = dateToken(match[1]);
    const end = dateToken(match[2]);
    const current = /^(present|current|now)$/i.test(match[2]);
    const usable =
        start !== null && (current || (end !== null && end >= start));
    return {
        heading: line
            .slice(0, match.index)
            .replace(/[\s|·–—(-]+$/u, '')
            .trim(),
        dates: {
            start: usable ? start : null,
            end: usable ? end : null,
            current: usable && current,
            note: usable ? '' : match[0].trim().replace(/^[|·–—]\s*/, ''),
        },
    };
}

function splitCompany(line: string) {
    const [company, ...address] = line.split(/\s*[|·]\s*/u);
    const name = company.replace(companyLabel, '').trim();
    if (/^(?:remote|hybrid|on-?site)$/i.test(name) || addressLabel.test(name)) {
        return {
            company: '',
            address: [name.replace(addressLabel, ''), ...address]
                .join(' · ')
                .trim(),
        };
    }
    return {
        company: name,
        address: address.join(' · ').replace(addressLabel, '').trim(),
    };
}

function looksLikeHeading(line: string) {
    return (
        line.length > 0 &&
        line.length <= 120 &&
        !/[.!?]$/.test(line) &&
        line.split(/\s+/).length <= 15
    );
}

function isCompanyLine(line: string) {
    const { company } = splitCompany(line);
    return (
        looksLikeHeading(company.replace(/\b(Inc|Corp|Ltd|Co)\.$/i, '$1')) &&
        !addressLabel.test(company) &&
        !roleLabel.test(company) &&
        (!roleCue.test(company) ||
            /\b(?:corp|inc|llc|ltd|company|agency|university|college|department|foundation|office|services|studio)\b/i.test(
                company,
            ))
    );
}

export function emptyImportedRole() {
    return {
        id: crypto.randomUUID(),
        title: '',
        company: '',
        company_address: '',
        start_date: null as string | null,
        end_date: null as string | null,
        current: false,
        achievements: '',
    };
}

export function parseWorkExperience(lines: string[]) {
    const rows = lines.filter(
        (line) => line.trim() && !/^\s*(?:[-*_]\s*){3,}$/.test(line),
    );
    const roles: ReturnType<typeof emptyImportedRole>[] = [];
    const notes: string[] = [];
    let current: ReturnType<typeof emptyImportedRole> | undefined;
    let metadata = false;

    function applyDates(
        role: ReturnType<typeof emptyImportedRole>,
        dates: ReturnType<typeof splitPeriod>['dates'],
    ) {
        if (!dates) return;
        role.start_date = dates.start;
        role.end_date = dates.end;
        role.current = dates.current;
        if (dates.note) role.achievements = dates.note;
    }

    for (let index = 0; index < rows.length; index++) {
        const raw = rows[index];
        const clean = plain(raw);
        const { heading, dates } = splitPeriod(clean);
        const nextRaw = rows[index + 1] ?? '';
        const next = splitPeriod(plain(nextRaw));
        const nextEmployer = splitCompany(next.heading);
        const titled = /^#{1,6}\s+/.test(raw.trim()) || roleLabel.test(clean);
        let title = '';
        let company = '';
        let address = '';
        let combinedDates = dates;

        if (
            !bullet.test(raw.trim()) &&
            heading &&
            !companyLabel.test(heading) &&
            !addressLabel.test(heading)
        ) {
            const pair = heading.match(/^(.+?)\s+(?:at|[|·—–])\s*(.+)$/i);
            if (
                pair &&
                (titled ||
                    dates ||
                    roleCue.test(pair[1]) ||
                    roleCue.test(pair[2]) ||
                    /\s(?:at|·)\s/i.test(heading))
            ) {
                const first = pair[1].replace(roleLabel, '').trim();
                const rest = splitCompany(pair[2]);
                const reversed =
                    !titled &&
                    !roleCue.test(first) &&
                    roleCue.test(rest.company);
                title = reversed ? rest.company : first;
                company = reversed ? first : rest.company;
                address = rest.address;
            } else if (
                (titled || roleCue.test(heading)) &&
                !bullet.test(nextRaw.trim()) &&
                (companyLabel.test(next.heading) ||
                    isCompanyLine(next.heading)) &&
                (titled ||
                    companyLabel.test(next.heading) ||
                    dates ||
                    next.dates ||
                    splitPeriod(plain(rows[index + 2] ?? '')).dates ||
                    !current)
            ) {
                title = heading.replace(roleLabel, '').trim();
                ({ company, address } = nextEmployer);
                combinedDates ??= next.dates;
                index++;
            } else if (
                (!next.heading ||
                    (!nextEmployer.company && nextEmployer.address)) &&
                next.dates &&
                looksLikeHeading(heading) &&
                (titled || roleCue.test(heading))
            ) {
                // A date line can establish a role even when the PDF leaves out its employer.
                title = heading.replace(roleLabel, '').trim();
                address = nextEmployer.address;
                combinedDates ??= next.dates;
                index++;
            }
        }

        if (title) {
            current = {
                ...emptyImportedRole(),
                title,
                company,
                company_address: address,
            };
            applyDates(current, combinedDates);
            roles.push(current);
            metadata = true;
        } else if (current) {
            if (metadata && !heading && dates) {
                applyDates(current, dates);
            } else if (
                !current.company_address &&
                (addressLabel.test(clean) ||
                    (metadata &&
                        !bullet.test(raw.trim()) &&
                        !roleCue.test(clean) &&
                        clean.length <= 100 &&
                        officeCue.test(clean) &&
                        !/[.!?]$/.test(clean)))
            ) {
                current.company_address = clean
                    .replace(addressLabel, '')
                    .trim();
            } else {
                const description = raw
                    .trim()
                    .replace(/^(?:[-*+•▪]|\d+[.)])\s+/u, '');
                current.achievements = [current.achievements, description]
                    .filter(Boolean)
                    .join('\n');
                metadata = false;
            }
        } else {
            notes.push(raw);
        }
    }
    return { roles, notes };
}
