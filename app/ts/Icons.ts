/**
 * The icons the Pipelines page draws, as inline SVGs, in the style of GitLab's: a circle for each status (a tick for
 * passed, a cross for failed, and so on), and the icons on its buttons. They're drawn in currentColor, so a tone
 * class on them (or an element they're in) colours them.
 */


/**
 * The icons that aren't statuses.
 */
export enum IconName
{
    PLAY = "play",
    DOWNLOAD = "download",
    RETRY = "retry",
    CANCEL = "cancel",
    CHEVRON_DOWN = "chevron-down",
    CLOCK = "clock",
    CALENDAR = "calendar",
    BRANCH = "branch",
    COMMIT = "commit",
}


/**
 * The look of a status: the symbol inside its circle, and its tone.
 */
interface StatusLook
{
    symbol : Array<SvgShape>,
    tone : string,
    label : string
}


/**
 * One shape of an icon: an SVG element's name, and its attributes.
 */
interface SvgShape
{
    element : string,
    attributes : Record<string, string>
}


export class Icons
{
    private static readonly SVG_NAMESPACE = "http://www.w3.org/2000/svg";


    /**
     * A status's icon: a circle with a symbol in it, in the status's tone, e.g. a green circle with a tick for success.
     *
     * @param status - the job's, stage's or pipeline's status, as GitLab gives it, e.g. "success".
     *
     * @param allowsFailure - whether it's a job that's allowed to fail, whose failure GitLab shows as a warning.
     */
    public static createStatus(status : string, allowsFailure : boolean) : SVGSVGElement
    {
        let look = Icons.getStatusLook(status, allowsFailure);
        let ring = { cx: "8", cy: "8", r: "7", class: "status-icon-ring" };
        let circle : SvgShape = { element: "circle", attributes: ring };
        let svg = Icons.createSvg([circle, ...look.symbol]);
        svg.setAttribute("class", "status-icon " + look.tone + ((status === "running") ? " is-running" : ""));
        return svg;
    }


    /**
     * The words for a status, as GitLab shows them, e.g. "Passed" for "success".
     */
    public static getStatusLabel(status : string, allowsFailure : boolean) : string
    {
        return Icons.getStatusLook(status, allowsFailure).label;
    }


    /**
     * The tone class a status is shown in, e.g. "tone-success".
     */
    public static getStatusTone(status : string, allowsFailure : boolean) : string
    {
        return Icons.getStatusLook(status, allowsFailure).tone;
    }


    public static create(name : IconName) : SVGSVGElement
    {
        let line = function (path : string) : SvgShape { return { element: "path", attributes: { d: path } }; };

        let filled = function (path : string) : SvgShape {
            return { element: "path", attributes: { d: path, class: "icon-fill" } };
        };

        let shapes : Record<IconName, Array<SvgShape>> = {
            [IconName.PLAY]: [filled("M5 3.5v9l7.5-4.5z")],
            [IconName.DOWNLOAD]: [line("M8 2.5v7.5M4.75 6.75 8 10l3.25-3.25M2.75 11v2.25h10.5V11")],
            [IconName.RETRY]: [line("M12.75 8a4.75 4.75 0 1 1-1.4-3.36"), line("M12.25 2.25v2.75H9.5")],
            [IconName.CANCEL]: [line("M4 4l8 8M12 4l-8 8")],
            [IconName.CHEVRON_DOWN]: [line("M4.5 6.25 8 9.75l3.5-3.5")],
            [IconName.CLOCK]: [
                { element: "circle", attributes: { cx: "8", cy: "8", r: "6" } },
                line("M8 4.75V8l2.25 1.5"),
            ],
            [IconName.CALENDAR]: [
                { element: "rect", attributes: { x: "2.5", y: "3.5", width: "11", height: "10", rx: "1.5" } },
                line("M2.5 7h11M5.5 2v3M10.5 2v3"),
            ],
            [IconName.BRANCH]: [
                { element: "circle", attributes: { cx: "5", cy: "3.75", r: "1.5" } },
                { element: "circle", attributes: { cx: "5", cy: "12.25", r: "1.5" } },
                { element: "circle", attributes: { cx: "11", cy: "5.25", r: "1.5" } },
                line("M5 5.25v5.5M11 6.75c0 2.5-6 1.5-6 4"),
            ],
            [IconName.COMMIT]: [
                { element: "circle", attributes: { cx: "8", cy: "8", r: "2.5" } },
                line("M1.5 8h4M10.5 8h4"),
            ],
        };

        let svg = Icons.createSvg(shapes[name]);
        svg.setAttribute("class", "icon");
        return svg;
    }


    private static getStatusLook(status : string, allowsFailure : boolean) : StatusLook
    {
        let line = function (path : string) : SvgShape { return { element: "path", attributes: { d: path } }; };
        let dot = function (cy : string, r : string) : SvgShape {
            return { element: "circle", attributes: { cx: "8", cy: cy, r: r, class: "icon-fill" } };
        };

        let tick = [line("M4.75 8.25 7 10.5l4.25-4.75")];
        let cross = [line("M5.5 5.5l5 5M10.5 5.5l-5 5")];
        let pause = [line("M6.5 5.5v5M9.5 5.5v5")];
        let slash = [line("M5 11l6-6")];
        let half = [{ element: "path", attributes: { d: "M8 3.5a4.5 4.5 0 0 1 0 9z", class: "icon-fill" } }];
        let hub = { element: "circle", attributes: { cx: "8", cy: "8", r: "2" } };
        let gear = [hub, line("M8 3.5v1.5M8 11v1.5M3.5 8H5M11 8h1.5")];
        let clock = [line("M8 4.75V8l2 1.5")];
        let skip = [line("M5 5.5 7.5 8 5 10.5M8.5 5.5 11 8l-2.5 2.5")];
        let warning = [line("M8 4.5v4.25"), dot("11", "0.9")];
        let created = [dot("8", "2")];

        let looks : Record<string, StatusLook> = {
            success: { symbol: tick, tone: "tone-success", label: "Passed" },
            failed: { symbol: cross, tone: "tone-danger", label: "Failed" },
            running: { symbol: half, tone: "tone-info", label: "Running" },
            pending: { symbol: pause, tone: "tone-warning", label: "Pending" },
            preparing: { symbol: pause, tone: "tone-warning", label: "Preparing" },
            waiting_for_resource: { symbol: pause, tone: "tone-warning", label: "Waiting" },
            created: { symbol: created, tone: "tone-neutral", label: "Created" },
            canceled: { symbol: slash, tone: "tone-neutral", label: "Canceled" },
            canceling: { symbol: slash, tone: "tone-neutral", label: "Canceling" },
            skipped: { symbol: skip, tone: "tone-neutral", label: "Skipped" },
            manual: { symbol: gear, tone: "tone-neutral", label: "Manual" },
            scheduled: { symbol: clock, tone: "tone-neutral", label: "Scheduled" },
        };

        let look = looks[status] ?? { symbol: created, tone: "tone-neutral", label: status.replace(/_/g, " ") };

        if (status === "failed" && allowsFailure)
        {
            look = { symbol: warning, tone: "tone-warning", label: "Warning" };
        }

        return look;
    }


    private static createSvg(shapes : Array<SvgShape>) : SVGSVGElement
    {
        let svg = document.createElementNS(Icons.SVG_NAMESPACE, "svg");
        svg.setAttribute("viewBox", "0 0 16 16");
        svg.setAttribute("aria-hidden", "true");
        svg.setAttribute("focusable", "false");

        for (let shape of shapes)
        {
            let element = document.createElementNS(Icons.SVG_NAMESPACE, shape.element);

            for (let [name, value] of Object.entries(shape.attributes))
            {
                element.setAttribute(name, value);
            }

            svg.append(element);
        }

        return svg;
    }
}
