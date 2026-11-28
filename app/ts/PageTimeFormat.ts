/**
 * The format the pages show times in: a date and time, e.g. "27/11/2026, 10:47:38", in the time zone the server says,
 * in an element's data-time-zone attribute (set from TimeDisplay::TIME_ZONE), so the server is the only place that
 * says which.
 */
export class PageTimeFormat
{
    /**
     * @param element - the element whose data-time-zone attribute says the time zone.
     * @throws Error - if it doesn't have one.
     * @throws RangeError - if the browser doesn't know the time zone.
     */
    public static create(element : HTMLElement) : Intl.DateTimeFormat
    {
        let options : Intl.DateTimeFormatOptions = {
            timeZone: PageTimeFormat.readTimeZone(element),
            dateStyle: "short",
            timeStyle: "medium",
        };

        return new Intl.DateTimeFormat("en-GB", options);
    }


    /**
     * A format for just the date, in the same time zone, as a date input gives it, e.g. "2026-11-27", so a time can be
     * compared with a date the user picked (Canadian English writes dates that way).
     *
     * @param element - the element whose data-time-zone attribute says the time zone.
     * @throws Error - if it doesn't have one.
     * @throws RangeError - if the browser doesn't know the time zone.
     */
    public static createDateOnly(element : HTMLElement) : Intl.DateTimeFormat
    {
        let options : Intl.DateTimeFormatOptions = {
            timeZone: PageTimeFormat.readTimeZone(element),
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
        };

        return new Intl.DateTimeFormat("en-CA", options);
    }


    /**
     * @throws Error - if the element has no data-time-zone attribute.
     */
    private static readTimeZone(element : HTMLElement) : string
    {
        let timeZone = element.dataset.timeZone ?? "";

        if (timeZone === "")
        {
            throw new Error("The page's #" + element.id + " element has no data-time-zone attribute.");
        }

        return timeZone;
    }
}
