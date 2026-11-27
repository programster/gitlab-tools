/*
 * A project's burndown chart (see ViewBurndownChartPartial), hand-drawn as an SVG: the estimated hours remaining at
 * each record, and a dashed line to when they're predicted to reach zero. It's drawn with DOM methods and CSS classes,
 * with no style attributes, so the page's CSP can forbid inline styles, and it's redrawn to fit when the window is
 * resized.
 */


// [when (a UTC Unix timestamp), hours remaining]
type ChartPoint = [number, number];


// What the server sends (see ViewBurndownChartPartial::renderContent()).
interface ChartData
{
    points : Array<ChartPoint>;
    predicted_completion : number;  // a UTC Unix timestamp, or 0 if there are no records
}


const SVG_NAMESPACE = "http://www.w3.org/2000/svg";

// The chart's height, and its margins for the axes' labels, in viewBox units (which match pixels on screen).
const HEIGHT = 360;
const MARGIN = Object.freeze({ left: 56, right: 20, top: 16, bottom: 40 });

// The least room to leave for each date along the time axis, and the steps between them, in days.
const MIN_TICK_SPACING = 90;
const DAY_STEPS = Object.freeze([1, 2, 7, 14, 28, 56, 91, 182, 364]);
const SECONDS_PER_DAY = 86400;

// The narrowest the chart is drawn.
const MIN_WIDTH = 320;


export class BurndownChart
{
    private readonly m_figure : HTMLElement;
    private readonly m_svg : SVGSVGElement;
    private readonly m_data : ChartData;


    /**
     * @param figure - the chart's element, with the data in its data-chart attribute, as JSON, and an <svg> inside it.
     * @throws Error - if it has no data-chart attribute, or no <svg>.
     */
    public constructor(figure : HTMLElement)
    {
        let svg = figure.querySelector("svg");

        if (figure.dataset.chart === undefined)
        {
            throw new Error("The burndown chart's element is missing its data-chart attribute.");
        }

        if (!(svg instanceof SVGSVGElement))
        {
            throw new Error("The burndown chart's element is missing its <svg>.");
        }

        this.m_figure = figure;
        this.m_svg = svg;
        this.m_data = <ChartData> JSON.parse(figure.dataset.chart);
        const self = this;
        const handleResize = function () : void { self.draw(); };
        window.addEventListener("resize", handleResize);
        this.draw();
    }


    /**
     * Draw the chart to fit its element's width, replacing any drawn before.
     */
    private draw() : void
    {
        let width = Math.max(Math.round(this.m_figure.clientWidth), MIN_WIDTH);
        this.m_svg.setAttribute("viewBox", "0 0 " + width + " " + HEIGHT);
        this.m_svg.replaceChildren();

        if (this.m_data.points.length === 0)
        {
            let message = "No progress has been recorded yet. Run scripts/ProgressRecorder.php regularly to record it.";
            this.m_svg.append(BurndownChart.createText(width / 2, HEIGHT / 2, message, "burndown-chart-empty"));
        }
        else
        {
            this.drawChart(width);
        }
    }


    private drawChart(width : number) : void
    {
        let points = this.m_data.points;
        let startTime = points[0][0];
        let endTime = Math.max(this.m_data.predicted_completion, points[points.length - 1][0]);

        // A single record still needs a span of time to draw across.
        if (endTime <= startTime)
        {
            endTime = startTime + SECONDS_PER_DAY;
        }

        let maxHours = 0;

        for (let point of points)
        {
            maxHours = Math.max(maxHours, point[1]);
        }

        let hourStep = BurndownChart.chooseNiceStep(Math.max(maxHours, 1) / 5);
        let topHours = Math.ceil(Math.max(maxHours, 1) / hourStep) * hourStep;
        let plotWidth = width - MARGIN.left - MARGIN.right;
        let plotHeight = HEIGHT - MARGIN.top - MARGIN.bottom;

        const toX = function (time : number) : number {
            return MARGIN.left + ((time - startTime) / (endTime - startTime)) * plotWidth;
        };

        const toY = function (hours : number) : number {
            return MARGIN.top + plotHeight - (hours / topHours) * plotHeight;
        };

        this.drawHourAxis(hourStep, topHours, toY, width);
        this.drawTimeAxis(startTime, endTime, plotWidth, toX);

        let path = "";

        for (let index = 0; index < points.length; index++)
        {
            let command = (index === 0) ? "M" : "L";
            path += command + toX(points[index][0]).toFixed(1) + " " + toY(points[index][1]).toFixed(1);
        }

        this.m_svg.append(BurndownChart.createPath(path, "burndown-chart-line"));
        let lastPoint = points[points.length - 1];

        if (this.m_data.predicted_completion > lastPoint[0])
        {
            let predictionPath =
                "M" + toX(lastPoint[0]).toFixed(1) + " " + toY(lastPoint[1]).toFixed(1)
                + "L" + toX(this.m_data.predicted_completion).toFixed(1) + " " + toY(0).toFixed(1);

            this.m_svg.append(BurndownChart.createPath(predictionPath, "burndown-chart-prediction"));
            let completionText = "Predicted: " + BurndownChart.formatDate(this.m_data.predicted_completion);
            let labelX = toX(this.m_data.predicted_completion) - 4;
            let label = BurndownChart.createText(labelX, toY(0) - 8, completionText, "");
            label.setAttribute("text-anchor", "end");
            this.m_svg.append(label);
        }

        for (let point of points)
        {
            this.m_svg.append(BurndownChart.createPointMarker(toX(point[0]), toY(point[1]), point));
        }
    }


    /**
     * Draw the hours along the left, with a faint line across the chart at each.
     */
    private drawHourAxis(
        hourStep : number,
        topHours : number,
        toY : { (hours : number) : number },
        width : number
    ) : void
    {
        for (let hours = 0; hours <= topHours + (hourStep / 2); hours += hourStep)
        {
            let y = toY(hours);
            let gridLine = "M" + MARGIN.left + " " + y.toFixed(1) + "H" + (width - MARGIN.right);
            this.m_svg.append(BurndownChart.createPath(gridLine, "burndown-chart-grid"));
            let label = BurndownChart.createText(MARGIN.left - 8, y + 4, String(Math.round(hours * 100) / 100), "");
            label.setAttribute("text-anchor", "end");
            this.m_svg.append(label);
        }

        let middleY = MARGIN.top + ((HEIGHT - MARGIN.top - MARGIN.bottom) / 2);
        let title = BurndownChart.createText(14, middleY, "Hours", "");
        title.setAttribute("text-anchor", "middle");
        title.setAttribute("transform", "rotate(-90 14 " + middleY + ")");
        this.m_svg.append(title);
    }


    /**
     * Draw dates along the bottom, a whole number of days apart, as many as fit.
     */
    private drawTimeAxis(
        startTime : number,
        endTime : number,
        plotWidth : number,
        toX : { (time : number) : number }
    ) : void
    {
        let maxTicks = Math.max(Math.floor(plotWidth / MIN_TICK_SPACING), 1);
        let spanDays = (endTime - startTime) / SECONDS_PER_DAY;
        let stepDays = DAY_STEPS[DAY_STEPS.length - 1];

        for (let candidate of Array.from(DAY_STEPS).reverse())
        {
            if (spanDays / candidate <= maxTicks)
            {
                stepDays = candidate;
            }
        }

        let firstTick = Math.ceil(startTime / SECONDS_PER_DAY) * SECONDS_PER_DAY;
        let axisY = HEIGHT - MARGIN.bottom;
        let axisPath = "M" + MARGIN.left + " " + axisY + "H" + (MARGIN.left + plotWidth);
        this.m_svg.append(BurndownChart.createPath(axisPath, "burndown-chart-axis"));

        for (let tick = firstTick; tick <= endTime; tick += stepDays * SECONDS_PER_DAY)
        {
            let label = BurndownChart.createText(toX(tick), axisY + 20, BurndownChart.formatDate(tick), "");
            label.setAttribute("text-anchor", "middle");
            this.m_svg.append(label);
        }
    }


    /**
     * A dot for a record, which shows its date and hours remaining when hovered over.
     */
    private static createPointMarker(x : number, y : number, point : ChartPoint) : SVGCircleElement
    {
        let marker = document.createElementNS(SVG_NAMESPACE, "circle");
        marker.setAttribute("class", "burndown-chart-point");
        marker.setAttribute("cx", x.toFixed(1));
        marker.setAttribute("cy", y.toFixed(1));
        marker.setAttribute("r", "4");
        let title = document.createElementNS(SVG_NAMESPACE, "title");
        title.textContent = BurndownChart.formatDate(point[0]) + ": " + point[1] + " hours remaining";
        marker.append(title);
        return marker;
    }


    private static createPath(path : string, className : string) : SVGPathElement
    {
        let element = document.createElementNS(SVG_NAMESPACE, "path");
        element.setAttribute("class", className);
        element.setAttribute("d", path);
        return element;
    }


    /**
     * Text at a point, set with textContent, so it can never be read as markup.
     */
    private static createText(x : number, y : number, text : string, className : string) : SVGTextElement
    {
        let element = document.createElementNS(SVG_NAMESPACE, "text");
        element.setAttribute("x", x.toFixed(1));
        element.setAttribute("y", y.toFixed(1));
        element.setAttribute("class", ("burndown-chart-text " + className).trim());
        element.textContent = text;
        return element;
    }


    /**
     * A round step between ticks that's at least the rough step, e.g. 1, 2, 5, 10, 20, 50...
     */
    private static chooseNiceStep(roughStep : number) : number
    {
        let magnitude = Math.pow(10, Math.floor(Math.log10(roughStep)));
        let step = magnitude * 10;

        for (let multiple of [5, 2, 1])
        {
            if (magnitude * multiple >= roughStep)
            {
                step = magnitude * multiple;
            }
        }

        return step;
    }


    private static formatDate(timestamp : number) : string
    {
        let options : Intl.DateTimeFormatOptions = { day: "numeric", month: "short", year: "numeric" };
        return new Date(timestamp * 1000).toLocaleDateString("en-GB", options);
    }
}
