import { BurndownChart } from './BurndownChart.js';
import { ExportButton } from './ExportButton.js';

/*
 * A project page's entry module.
 */

let chartElement = document.querySelector(".burndown-chart");
let exportResult = document.getElementById("export-result");
let exportButton = document.getElementById("export-button");

if (!(chartElement instanceof HTMLElement))
{
    throw new Error("The project page is missing its .burndown-chart element.");
}

if (!(exportResult instanceof HTMLElement))
{
    throw new Error("The project page is missing its #export-result element.");
}

new BurndownChart(chartElement);

// The Export button is only there when GitLab could upload the export to this site's address.
if (exportButton instanceof HTMLButtonElement)
{
    new ExportButton(exportButton, exportResult);
}
