<?php

declare(strict_types=1);

namespace Architex\Platform\Engineering;

final class EngineeringCalculatorService
{
    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function calculate(string $calculatorId, array $input): array
    {
        $calculation = match ($calculatorId) {
            'beam_quick_check' => $this->beam($input),
            'rational_runoff_calculator' => $this->runoff($input),
            'voltage_drop_calculator' => $this->voltageDrop($input),
            'concrete_quantity_calculator' => $this->concrete($input),
            'masonry_quantity_calculator' => $this->masonry($input),
            'finishes_quantity_calculator' => $this->finishes($input),
            'tender_rate_build_up_calculator' => $this->rateBuildUp($input),
            'labour_productivity_calculator' => $this->productivity($input),
            default => throw new EngineeringCalculatorException('engineering_calculator_not_found'),
        };

        return [
            'calculatorId' => $calculatorId,
            'calculatorVersion' => '1.0.0',
            'formulaVersion' => $calculation['formulaVersion'],
            'calculationClass' => $calculation['calculationClass'],
            'discipline' => $calculation['discipline'],
            'sourceReference' => $calculation['sourceReference'],
            'assumptions' => $calculation['assumptions'],
            'results' => $calculation['results'],
            'riskFlags' => $calculation['riskFlags'],
            'nextAction' => $calculation['nextAction'],
            'professionalRoleRequired' => $calculation['professionalRoleRequired'],
            'issueEligible' => true,
            'professionalSignoffRequired' => true,
            'advisoryOnly' => true,
            'certifiesCompliance' => false,
            'limitations' => 'A calculator result is a controlled working record only. It does not certify compliance, select a design solution, or replace project-specific review by the responsible competent professional.',
        ] + $this->document($calculatorId, $input, $calculation);
    }

    /**
     * The calculation sheet the user reads and prints: inputs, working, results and the verdict.
     * @param array<string,mixed> $input @param array<string,mixed> $c @return array<string,mixed>
     */
    private function document(string $id, array $input, array $c): array
    {
        $r = $c['results']; $f = static fn(float|int $v, int $d = 2): string => number_format((float)$v, $d, '.', ' ');
        $v = static fn(string $k): float => (float)$input[$k];
        $flags = $c['riskFlags'] === [] ? [] : [['heading' => 'Flags', 'head' => ['No.', 'Flag'], 'rows' => array_map(static fn($x, $i) => [(string)($i + 1), $x], $c['riskFlags'], array_keys($c['riskFlags']))]];
        $tail = array_merge($flags, [['heading' => 'Assumptions', 'head' => ['No.', 'Assumption'], 'rows' => array_map(static fn($x, $i) => [(string)($i + 1), $x], $c['assumptions'], array_keys($c['assumptions']))], ['heading' => 'Next step', 'text' => $c['nextAction']]]);
        switch ($id) {
            case 'beam_quick_check':
                $ok = $r['screeningOutcome'] === 'within_user_limits';
                return ['document' => ['type' => 'beam_check', 'title' => 'Beam quick check: simply supported, ' . $f($v('spanM')) . ' m span', 'headline' => ($ok ? 'PASSES' : 'FAILS') . ' your limits: stress ' . $f($r['stressUtilisation'] * 100, 1) . ' %, deflection ' . $f($r['deflectionUtilisation'] * 100, 1) . ' % utilised',
                    'meta' => [['Span', $f($v('spanM')) . ' m'], ['Uniform load w', $f($v('udlKnPerM')) . ' kN/m'], ['Midspan point load P', $f($v('pointLoadKn')) . ' kN'], ['Elastic modulus E', $f($v('elasticModulusMpa'), 0) . ' MPa'], ['Second moment of area I', $f($v('inertiaMm4'), 0) . ' mm⁴'], ['Section modulus Z', $f($v('sectionModulusMm3'), 0) . ' mm³'], ['Allowable bending stress', $f($v('allowableStressMpa')) . ' MPa'], ['Deflection limit', 'span / ' . $f($v('deflectionLimitRatio'), 0)]],
                    'sections' => array_merge([['heading' => 'Results', 'head' => ['Check', 'Working', 'Result', 'Limit', 'Utilisation'], 'rows' => [
                        ['Maximum moment', 'M = wL²/8 + PL/4', $f($r['maximumMomentKnM']) . ' kNm', '', ''],
                        ['Bending stress', 'σ = M / Z', $f($r['bendingStressMpa']) . ' MPa', $f($v('allowableStressMpa')) . ' MPa', $f($r['stressUtilisation'] * 100, 1) . ' %'],
                        ['Midspan deflection', 'δ = 5wL⁴/384EI + PL³/48EI', $f($r['midspanDeflectionMm']) . ' mm', $f($r['deflectionLimitMm']) . ' mm', $f($r['deflectionUtilisation'] * 100, 1) . ' %']],
                        'foot' => [['Verdict', '', $ok ? 'Within your limits' : 'Exceeds a limit', '', '']]]], $tail)]];
            case 'voltage_drop_calculator':
                $ok = $r['screeningOutcome'] === 'within_user_limit'; $three = ($input['phase'] ?? '') === 'three_phase';
                return ['document' => ['type' => 'voltage_drop', 'title' => 'Voltage drop: ' . ($three ? 'three-phase' : 'single-phase') . ' ' . $f($v('currentA'), 0) . ' A over ' . $f($v('routeLengthM'), 0) . ' m', 'headline' => ($ok ? 'PASSES' : 'FAILS') . ': ' . $f($r['voltageDropV']) . ' V drop (' . $f($r['voltageDropPercent']) . ' %) against a ' . $f($v('maximumDropPercent')) . ' % limit',
                    'meta' => [['Supply', ($three ? 'Three-phase' : 'Single-phase') . ', ' . $f($v('nominalVoltageV'), 0) . ' V'], ['Design current', $f($v('currentA')) . ' A'], ['Route length (one way)', $f($v('routeLengthM')) . ' m'], ['Conductor R', $f($v('resistanceOhmPerKm'), 3) . ' Ω/km'], ['Conductor X', $f($v('reactanceOhmPerKm'), 3) . ' Ω/km'], ['Power factor', $f($v('powerFactor'), 2)], ['Maximum drop allowed', $f($v('maximumDropPercent')) . ' %']],
                    'sections' => array_merge([['heading' => 'Results', 'head' => ['Item', 'Working', 'Result'], 'rows' => [
                        ['Voltage drop', ($three ? '√3' : '2') . ' × I × (R cosφ + X sinφ) × L', $f($r['voltageDropV']) . ' V'],
                        ['Voltage drop %', 'drop / nominal × 100', $f($r['voltageDropPercent']) . ' %'],
                        ['Voltage at the load', 'nominal − drop', $f($r['receivingVoltageV']) . ' V']],
                        'foot' => [['Verdict', '', $ok ? 'Within the limit' : 'Exceeds the limit: use a bigger cable or shorten the run']]]], $tail)]];
            case 'rational_runoff_calculator':
                return ['document' => ['type' => 'runoff', 'title' => 'Stormwater peak flow (rational method)', 'headline' => 'Peak flow ' . $f($r['peakFlowLitresPerSecond']) . ' L/s (' . $f($r['peakFlowM3PerSecond'], 4) . ' m³/s)',
                    'meta' => [['Catchment area', $f($v('catchmentAreaM2'), 0) . ' m² (' . $f($v('catchmentAreaM2') / 10000, 4) . ' ha)'], ['Runoff coefficient C', $f($v('runoffCoefficient'), 2)], ['Rainfall intensity i', $f($v('rainfallIntensityMmPerHour')) . ' mm/h']],
                    'sections' => array_merge([['heading' => 'Results', 'head' => ['Item', 'Working', 'Result'], 'rows' => [
                        ['Peak flow', 'Q = C × i × A / 3 600 (A in m², i in mm/h)', $f($r['peakFlowLitresPerSecond']) . ' L/s'],
                        ['Peak flow', 'Q / 1 000', $f($r['peakFlowM3PerSecond'], 4) . ' m³/s'],
                        ['Volume in 1 hour at peak', 'Q × 3 600', $f($r['peakFlowLitresPerSecond'] * 3.6, 1) . ' m³']]]], $tail)]];
            case 'labour_productivity_calculator':
                $weeks = $r['elapsedWorkingDays'] / 5;
                return ['document' => ['type' => 'labour_productivity', 'title' => 'Labour programme: ' . $f($v('quantity')) . ' ' . $r['unit'], 'headline' => $f($r['elapsedWorkingDays']) . ' working days with ' . $f($v('parallelCrews'), 0) . ' crew' . ($v('parallelCrews') == 1.0 ? '' : 's') . ' (' . $f($weeks, 1) . ' five-day weeks)',
                    'meta' => [['Quantity', $f($v('quantity')) . ' ' . $r['unit']], ['Output per crew per day', $f($v('productivityPerCrewDay')) . ' ' . $r['unit']], ['Crews working in parallel', $f($v('parallelCrews'), 0)], ['Hours per day', $f($v('hoursPerDay'), 1)]],
                    'sections' => array_merge([['heading' => 'Results', 'head' => ['Item', 'Working', 'Result'], 'rows' => [
                        ['Crew-days', 'quantity / output per crew-day', $f($r['crewDays'])],
                        ['Working days on site', 'crew-days / crews', $f($r['elapsedWorkingDays'])],
                        ['Working hours', 'days × hours per day', $f($r['elapsedWorkingHours'])],
                        ['Five-day weeks', 'days / 5', $f($weeks, 1)]]]], $tail)]];
            case 'tender_rate_build_up_calculator':
                $q = $v('quantity'); $u = $r['unit']; $sub = $r['directCostPerUnit'] + $r['overheadsPerUnit']; $sub2 = $sub + $r['profitPerUnit'];
                return ['document' => ['type' => 'rate_build_up', 'title' => 'Tender rate build-up per ' . $u, 'headline' => 'Rate R ' . $f($r['ratePerUnit']) . ' per ' . $u . ', total R ' . $f($r['total']) . ' for ' . $f($q) . ' ' . $u,
                    'meta' => [['Quantity', $f($q) . ' ' . $u], ['Overheads', $f($v('overheadsPercent')) . ' % on direct cost'], ['Profit', $f($v('profitPercent')) . ' % on cost plus overheads'], ['Risk', $f($v('riskPercent')) . ' % on cost, overheads and profit']],
                    'sections' => array_merge([['heading' => 'Build-up', 'head' => ['Item', 'Per ' . $u, 'For ' . $f($q) . ' ' . $u], 'rows' => [
                        ['Materials', 'R ' . $f($v('materialsPerUnit')), 'R ' . $f($v('materialsPerUnit') * $q)],
                        ['Labour', 'R ' . $f($v('labourPerUnit')), 'R ' . $f($v('labourPerUnit') * $q)],
                        ['Plant', 'R ' . $f($v('plantPerUnit')), 'R ' . $f($v('plantPerUnit') * $q)],
                        ['Subcontract', 'R ' . $f($v('subcontractPerUnit')), 'R ' . $f($v('subcontractPerUnit') * $q)],
                        ['Direct cost', 'R ' . $f($r['directCostPerUnit']), 'R ' . $f($r['directCostPerUnit'] * $q)],
                        ['Overheads ' . $f($v('overheadsPercent')) . ' %', 'R ' . $f($r['overheadsPerUnit']), 'R ' . $f($r['overheadsPerUnit'] * $q)],
                        ['Profit ' . $f($v('profitPercent')) . ' %', 'R ' . $f($r['profitPerUnit']), 'R ' . $f($r['profitPerUnit'] * $q)],
                        ['Risk ' . $f($v('riskPercent')) . ' %', 'R ' . $f($r['riskPerUnit']), 'R ' . $f($r['riskPerUnit'] * $q)]],
                        'foot' => [['Tender rate (excl. VAT)', 'R ' . $f($r['ratePerUnit']), 'R ' . $f($r['total'])]]]], $tail)]];
        }
        return [];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function beam(array $input): array
    {
        $spanM=$this->positive($input,'spanM');$udl=$this->nonNegative($input,'udlKnPerM');$point=$this->nonNegative($input,'pointLoadKn');
        $elasticModulus=$this->positive($input,'elasticModulusMpa');$inertia=$this->positive($input,'inertiaMm4');$sectionModulus=$this->positive($input,'sectionModulusMm3');
        $allowableStress=$this->positive($input,'allowableStressMpa');$limitRatio=$this->positive($input,'deflectionLimitRatio');
        if($udl===0.0&&$point===0.0)throw new EngineeringCalculatorException('engineering_input_invalid');
        $spanMm=$spanM*1000;$maximumMoment=$udl*$spanM*$spanM/8+$point*$spanM/4;
        $stress=$maximumMoment*1_000_000/$sectionModulus;
        $deflection=5*$udl*($spanMm**4)/(384*$elasticModulus*$inertia)+$point*1000*($spanMm**3)/(48*$elasticModulus*$inertia);
        $deflectionLimit=$spanMm/$limitRatio;$stressUtilisation=$stress/$allowableStress;$deflectionUtilisation=$deflection/$deflectionLimit;
        return $this->definition(
            'beam-static-udl-point-v1','engineering_screening','structural',
            'NASA Technical Reports Server 19880009564; simply-supported beam elastic formula. Section properties, loads, limits and material properties remain user-supplied.',
            ['Simply supported prismatic beam.','Uniform load acts over the full span and point load acts at midspan.','Linear-elastic, small-deflection behavior; stability, shear, lateral restraint, connections, combinations and code factors are outside this quick check.'],
            ['maximumMomentKnM'=>$this->round($maximumMoment),'bendingStressMpa'=>$this->round($stress),'midspanDeflectionMm'=>$this->round($deflection,4),'deflectionLimitMm'=>$this->round($deflectionLimit,4),'stressUtilisation'=>$this->round($stressUtilisation,4),'deflectionUtilisation'=>$this->round($deflectionUtilisation,4),'screeningOutcome'=>max($stressUtilisation,$deflectionUtilisation)<=1?'within_user_limits':'exceeds_user_limit'],
            max($stressUtilisation,$deflectionUtilisation)>1?['A user-entered screening limit is exceeded.']:[],
            'Verify loads, combinations, section properties, stability, material design values and applicable standards before relying on the member design.','structural_engineer'
        );
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function runoff(array $input): array
    {
        $area=$this->positive($input,'catchmentAreaM2');$coefficient=$this->number($input,'runoffCoefficient');$intensity=$this->positive($input,'rainfallIntensityMmPerHour');
        if($coefficient<=0||$coefficient>1)throw new EngineeringCalculatorException('engineering_input_invalid');
        $litresPerSecond=$coefficient*$intensity*$area/3600;
        return $this->definition('rational-method-si-v1','engineering_screening','civil',
            'FHWA Hydraulic Design Series 4, section 2.5 Rational Method; Q = C i A / 360 for hectares and m3/s, converted here from m2 to L/s.',
            ['Rainfall intensity is uniform for a duration equal to the time of concentration.','The entire catchment contributes at peak flow.','The user selects an appropriate runoff coefficient and rainfall intensity for the site and recurrence interval.','Storage, routing, inlet capacity, climate-change allowance and downstream capacity are excluded.'],
            ['peakFlowLitresPerSecond'=>$this->round($litresPerSecond,4),'peakFlowM3PerSecond'=>$this->round($litresPerSecond/1000,6)],
            $area>800000?['The catchment exceeds the FHWA small-catchment use boundary of 80 hectares.']:[],
            'A civil professional must verify catchment delineation, time of concentration, design rainfall, routing and authority requirements.','civil_engineer');
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function voltageDrop(array $input): array
    {
        $phase=$input['phase']??null;if(!in_array($phase,['single_phase','three_phase'],true))throw new EngineeringCalculatorException('engineering_input_invalid');
        $voltage=$this->positive($input,'nominalVoltageV');$current=$this->positive($input,'currentA');$lengthKm=$this->positive($input,'routeLengthM')/1000;
        $resistance=$this->nonNegative($input,'resistanceOhmPerKm');$reactance=$this->nonNegative($input,'reactanceOhmPerKm');$powerFactor=$this->number($input,'powerFactor');$limit=$this->positive($input,'maximumDropPercent');
        if($powerFactor<=0||$powerFactor>1||$limit>100)throw new EngineeringCalculatorException('engineering_input_invalid');
        $reactiveFactor=sqrt(max(0,1-$powerFactor*$powerFactor));$phaseFactor=$phase==='three_phase'?sqrt(3):2;
        $drop=$phaseFactor*$current*($resistance*$powerFactor+$reactance*$reactiveFactor)*$lengthKm;$percent=$drop/$voltage*100;
        return $this->definition('ac-voltage-drop-rx-v1','engineering_screening','electrical',
            'First-principles AC circuit voltage-drop equation using user-supplied conductor resistance and reactance per kilometre; no cable table or protective-device selection is embedded.',
            ['Balanced steady-state circuit.','Route length is one-way; the phase multiplier accounts for the return path.','Resistance/reactance values, operating temperature, grouping, harmonics, starting current and installation conditions remain the user’s responsibility.'],
            ['voltageDropV'=>$this->round($drop,4),'voltageDropPercent'=>$this->round($percent,4),'receivingVoltageV'=>$this->round($voltage-$drop,4),'screeningOutcome'=>$percent<=$limit?'within_user_limit':'exceeds_user_limit'],
            $percent>$limit?['The calculated drop exceeds the user-entered limit.']:[],
            'An electrical professional must verify cable data, current-carrying capacity, protection, fault conditions and applicable wiring rules.','electrical_engineer');
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private const CONCRETE_MIXES=[
        '1:3:6'=>['label'=>'1:3:6 nominal mix (indicative 10 MPa, blinding and mass fill)','parts'=>[1.0,3.0,6.0]],
        '1:2:4'=>['label'=>'1:2:4 nominal mix (indicative 15 MPa, light foundations and surface beds)','parts'=>[1.0,2.0,4.0]],
        '1:1.5:3'=>['label'=>'1:1.5:3 nominal mix (indicative 20 MPa, general structural)','parts'=>[1.0,1.5,3.0]],
        '1:1:2'=>['label'=>'1:1:2 nominal mix (indicative 25 MPa)','parts'=>[1.0,1.0,2.0]],
    ];
    private const CEMENT_BULK_DENSITY_KG_M3=1440.0;
    private const CEMENT_BAG_KG=50.0;

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function concrete(array $input): array
    {
        $elements=$input['elements']??null;if(!is_array($elements)||$elements===[]||count($elements)>200)throw new EngineeringCalculatorException('engineering_input_invalid');
        $rows=[];$net=0.0;foreach($elements as$element){if(!is_array($element))throw new EngineeringCalculatorException('engineering_input_invalid');$reference=$this->text($element,'reference');$volume=$this->positive($element,'lengthM')*$this->positive($element,'widthM')*$this->positive($element,'depthM')*$this->positive($element,'quantity');$net+=$volume;$rows[]=['reference'=>$reference,'volumeM3'=>$this->round($volume,4)];}
        $waste=$this->percentage($input,'wastePercent');$order=$net*(1+$waste/100);
        $results=['elements'=>$rows,'netVolumeM3'=>$this->round($net,4),'wastePercent'=>$waste,'wasteVolumeM3'=>$this->round($order-$net,4),'orderVolumeM3'=>$this->round($order,4)];
        $assumptions=['Elements are rectangular and dimensions are in metres.','Waste allowance is user-entered.','Excavation tolerance, overbreak, reinforcement displacement, construction joints and pump losses are excluded.'];
        $mix=$input['mix']??null;$formula='rectangular-volume-v1';$source='Geometric volume from user-entered rectangular dimensions; no mix design or supplier allowance table is embedded.';
        if($mix!==null&&$mix!=='none'&&$mix!==''){
            if(!is_string($mix))throw new EngineeringCalculatorException('engineering_input_invalid');
            if($mix==='custom'){$parts=[$this->positive($input,'cementParts'),$this->positive($input,'sandParts'),$this->positive($input,'stoneParts')];$label=sprintf('Custom %s:%s:%s volumetric mix',$this->trimNumber($parts[0]),$this->trimNumber($parts[1]),$this->trimNumber($parts[2]));}
            elseif(isset(self::CONCRETE_MIXES[$mix])){$parts=self::CONCRETE_MIXES[$mix]['parts'];$label=self::CONCRETE_MIXES[$mix]['label'];}
            else throw new EngineeringCalculatorException('engineering_input_invalid');
            $dry=array_key_exists('dryVolumeFactor',$input)?$this->positive($input,'dryVolumeFactor'):1.54;if($dry<1.0||$dry>2.0)throw new EngineeringCalculatorException('engineering_input_invalid');
            $sum=array_sum($parts);$dryVolume=$order*$dry;$cementM3=$dryVolume*$parts[0]/$sum;$cementKg=$cementM3*self::CEMENT_BULK_DENSITY_KG_M3;$bagsExact=$cementKg/self::CEMENT_BAG_KG;
            $results['mix']=['id'=>$mix,'label'=>$label,'ratio'=>implode(':',array_map(fn(float$p):string=>$this->trimNumber($p),$parts)),'dryVolumeFactor'=>$dry,'dryVolumeM3'=>$this->round($dryVolume,3)];
            $results['materials']=['cementKg'=>$this->round($cementKg,1),'cementBags50kg'=>(int)ceil($bagsExact-1e-9),'cementBagsExact'=>$this->round($bagsExact,2),'sandM3'=>$this->round($dryVolume*$parts[1]/$sum,3),'stoneM3'=>$this->round($dryVolume*$parts[2]/$sum,3)];
            $formula='rectangular-volume-mix-v2';$source='Geometric volume plus dry-volume method: order volume × dry volume factor, split by the volumetric mix ratio; cement at 1440 kg/m³ loose bulk density in 50 kg bags.';
            $assumptions[]='Materials are calculated on the order volume (including waste) using the dry volume factor '.$this->trimNumber($dry).'.';
            $assumptions[]='Nominal mix strengths are indicative only. Structural concrete strength must come from an approved mix design or ready-mix supplier, not from this ratio.';
        }
        return $this->definition($formula,'quantity_estimate','construction',$source,$assumptions,$results,[],'Verify geometry against current coordinated drawings and agree mix, ordering allowance and batching with the contractor and supplier.','quantity_surveyor_or_responsible_contractor');
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function masonry(array $input): array
    {
        $gross=$this->positive($input,'grossWallAreaM2');$openings=$this->nonNegative($input,'openingsAreaM2');$length=$this->positive($input,'unitLengthM');$height=$this->positive($input,'unitHeightM');
        $waste=array_key_exists('wastePercent',$input)?$this->percentage($input,'wastePercent'):5.0;
        $joint=array_key_exists('jointMm',$input)?$this->nonNegative($input,'jointMm'):10.0;if($joint>30)throw new EngineeringCalculatorException('engineering_input_invalid');
        if($length>1.0||$height>1.0)throw new EngineeringCalculatorException('engineering_input_invalid');
        if($openings>=$gross)throw new EngineeringCalculatorException('engineering_input_invalid');
        $net=$gross-$openings;$moduleLength=$length+$joint/1000;$moduleHeight=$height+$joint/1000;$perM2=1/($moduleLength*$moduleHeight);$raw=$net*$perM2;$order=(int)ceil($raw*(1+$waste/100)-1e-9);
        return $this->definition('masonry-face-area-v2','quantity_estimate','construction','Net wall face area divided by the unit face area plus the mortar joint (unit length + joint) × (unit height + joint); no proprietary product coverage is embedded.',['Unit length and height are the actual unit face size, without the joint. The mortar joint is added to each.','Joint thickness defaults to 10 mm and can be changed.','Quantity is for a single-leaf wall face (half-brick). Multiply for double-leaf walls.','Returns, piers, cuts, bonds, lintels and breakage are represented only by the waste allowance.'],['netWallAreaM2'=>$this->round($net),'jointMm'=>$joint,'moduleSizeMm'=>$this->trimNumber(round($moduleLength*1000,1)).' × '.$this->trimNumber(round($moduleHeight*1000,1)),'unitsPerM2'=>$this->round($perM2,2),'netUnits'=>$this->round($raw,2),'wastePercent'=>$waste,'unitsToOrder'=>$order],[],'Verify unit size, joint, bond, wall thickness, openings and current drawings before procurement.','quantity_surveyor_or_responsible_contractor');
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function finishes(array $input): array
    {
        $mode=$input['mode']??null;if(!in_array($mode,['paint','tile'],true))throw new EngineeringCalculatorException('engineering_input_invalid');$area=$this->positive($input,'surfaceAreaM2');$waste=$this->percentage($input,'wastePercent');
        if($mode==='tile'){$packCoverage=$this->positive($input,'packCoverageM2');$net=$area/$packCoverage;$order=ceil($net*(1+$waste/100)-1e-9);
            return $this->definition('finishes-coverage-v1','quantity_estimate','construction','First-principles coverage arithmetic using user-entered product coverage; no manufacturer performance claim is embedded.',['Substrate, preparation, pattern, cuts and product-specific application rates must be checked.','Waste allowance is user-entered.'],['mode'=>'tile','basis'=>'surface area ÷ user-entered pack coverage','netQuantity'=>$this->round($net,4),'quantityToOrder'=>$this->round($order,4),'unit'=>'packs'],[],'Confirm current surface schedule, product data sheet, pack size and installer allowance before procurement.','quantity_surveyor_or_responsible_contractor');}
        $coats=$this->positive($input,'coats');$coverage=$this->positive($input,'coverageM2PerLitre');$net=$area*$coats/$coverage;$needed=$net*(1+$waste/100);
        $sizes=$this->tinSizes($input['tinSizesL']??null);$plan=$this->tinPlan($needed,$sizes);
        $tins=[];foreach($plan['counts'] as$size=>$count)if($count>0)$tins[]=['sizeL'=>$size,'count'=>$count];
        $summary=implode(' + ',array_map(fn(array$t):string=>$t['count'].' × '.$this->trimNumber($t['sizeL']).' L',$tins));
        return $this->definition('finishes-coverage-tins-v2','quantity_estimate','construction','Surface area × coats ÷ coverage, plus waste, rounded up to whole tins of the listed sizes with the least spare paint, then the fewest tins.',['Substrate, preparation, primer and product-specific spread rates must be checked on the product data sheet.','Waste allowance is user-entered.','Tin sizes default to 20 L, 5 L and 1 L and can be changed.'],['mode'=>'paint','basis'=>'surface area × coats ÷ coverage','surfaceAreaM2'=>$this->round($area),'coats'=>$coats,'coverageM2PerLitre'=>$coverage,'netLitres'=>$this->round($net,2),'wastePercent'=>$waste,'litresNeeded'=>$this->round($needed,2),'tins'=>$tins,'tinsToOrder'=>$summary,'tinCount'=>array_sum($plan['counts']),'litresOrdered'=>$this->round($plan['total'],2),'spareLitres'=>$this->round($plan['total']-$needed,2),'netQuantity'=>$this->round($net,4),'quantityToOrder'=>$this->round($plan['total'],4),'unit'=>'litres'],[],'Confirm current surface schedule, product data sheet, tin sizes and applicator allowance before procurement.','quantity_surveyor_or_responsible_contractor');
    }

    /** @return list<float> */
    private function tinSizes(mixed $raw): array
    {
        if($raw===null||$raw==='')return[20.0,5.0,1.0];
        $items=is_array($raw)?$raw:(is_string($raw)?preg_split('/[\s,;]+/',trim($raw)):null);if(!is_array($items))throw new EngineeringCalculatorException('engineering_input_invalid');
        $sizes=[];foreach($items as$item){$item=is_string($item)?trim(preg_replace('/\s*l\z/i','',trim($item))??''):$item;if($item==='')continue;if(!is_int($item)&&!is_float($item)&&!(is_string($item)&&is_numeric($item)))throw new EngineeringCalculatorException('engineering_input_invalid');$v=round((float)$item,1);if($v<0.1||$v>100)throw new EngineeringCalculatorException('engineering_input_invalid');$sizes[]=$v;}
        $sizes=array_values(array_unique($sizes,SORT_REGULAR));rsort($sizes);if($sizes===[]||count($sizes)>6)throw new EngineeringCalculatorException('engineering_input_invalid');return$sizes;
    }

    /** Least total volume that covers the need, then fewest tins. Works in 0.1 L units. @param list<float> $sizes @return array{counts:array<string,int>,total:float} */
    private function tinPlan(float $needed,array $sizes): array
    {
        $units=array_map(fn(float$s):int=>(int)round($s*10),$sizes);$target=(int)ceil(round($needed*10,6));if($target>200000)throw new EngineeringCalculatorException('engineering_input_invalid');$limit=$target+max($units);
        $best=array_fill(0,$limit+1,PHP_INT_MAX);$from=array_fill(0,$limit+1,-1);$best[0]=0;
        for($t=1;$t<=$limit;$t++)foreach($units as$i=>$u)if($u<=$t&&$best[$t-$u]!==PHP_INT_MAX&&$best[$t-$u]+1<$best[$t]){$best[$t]=$best[$t-$u]+1;$from[$t]=$i;}
        for($t=max($target,1);$t<=$limit;$t++)if($best[$t]!==PHP_INT_MAX){$counts=[];foreach($sizes as$s)$counts[(string)$s]=0;$x=$t;while($x>0){$i=$from[$x];$counts[(string)$sizes[$i]]++;$x-=$units[$i];}return['counts'=>$counts,'total'=>$t/10];}
        throw new EngineeringCalculatorException('engineering_input_invalid');
    }

    private function trimNumber(float $value): string{return rtrim(rtrim(number_format($value,3,'.',''),'0'),'.');}

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function rateBuildUp(array $input): array
    {
        $quantity=$this->positive($input,'quantity');$unit=$this->text($input,'unit');$materials=$this->nonNegative($input,'materialsPerUnit');$labour=$this->nonNegative($input,'labourPerUnit');$plant=$this->nonNegative($input,'plantPerUnit');$subcontract=$this->nonNegative($input,'subcontractPerUnit');
        $overheads=$this->percentage($input,'overheadsPercent');$profit=$this->percentage($input,'profitPercent');$risk=$this->percentage($input,'riskPercent');$direct=$materials+$labour+$plant+$subcontract;$withOverheads=$direct*(1+$overheads/100);$withProfit=$withOverheads*(1+$profit/100);$rate=$withProfit*(1+$risk/100);
        return $this->definition('sequential-rate-build-up-v1','commercial_estimate','commercial','Transparent sequential rate build-up from user-entered direct costs, overhead, profit and risk percentages.',['Overhead is applied to direct cost, profit to the overhead-inclusive subtotal, then risk to the profit-inclusive subtotal.','Currency, tax, escalation, measurement rules and market validity remain user-controlled.'],['unit'=>$unit,'directCostPerUnit'=>$this->round($direct),'overheadsPerUnit'=>$this->round($withOverheads-$direct),'profitPerUnit'=>$this->round($withProfit-$withOverheads),'riskPerUnit'=>$this->round($rate-$withProfit),'ratePerUnit'=>$this->round($rate),'total'=>$this->round($rate*$quantity)],[],'A responsible commercial professional must verify quotations, measurement basis, currency, tax, escalation and tender conditions.','quantity_surveyor');
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    private function productivity(array $input): array
    {
        $quantity=$this->positive($input,'quantity');$unit=$this->text($input,'unit');$productivity=$this->positive($input,'productivityPerCrewDay');$crews=$this->positive($input,'parallelCrews');$hours=$this->positive($input,'hoursPerDay');$crewDays=$quantity/$productivity;$elapsed=$crewDays/$crews;
        return $this->definition('crew-productivity-v1','programme_estimate','construction','Quantity divided by user-entered productivity per crew-day, adjusted by parallel crew count.',['Parallel crews are equally productive and can work without spatial or resource interference.','Weather, access, learning curve, rework, inspections and supply constraints are excluded unless reflected in the input rate.'],['unit'=>$unit,'crewDays'=>$this->round($crewDays,4),'elapsedWorkingDays'=>$this->round($elapsed,4),'elapsedWorkingHours'=>$this->round($elapsed*$hours,4)],[],'Validate productivity against current site conditions, crew composition, method, programme constraints and recent measured performance.','responsible_contractor');
    }

    /** @param list<string> $assumptions @param array<string,mixed> $results @param list<string> $riskFlags @return array<string,mixed> */
    private function definition(string $formulaVersion,string $calculationClass,string $discipline,string $sourceReference,array $assumptions,array $results,array $riskFlags,string $nextAction,string $professionalRoleRequired):array{return compact('formulaVersion','calculationClass','discipline','sourceReference','assumptions','results','riskFlags','nextAction','professionalRoleRequired');}
    /** @param array<string,mixed> $input */
    private function number(array $input,string $key):float{$value=$input[$key]??null;if(!is_int($value)&&!is_float($value)&&!(is_string($value)&&is_numeric($value)))throw new EngineeringCalculatorException('engineering_input_invalid');$number=(float)$value;if(!is_finite($number))throw new EngineeringCalculatorException('engineering_input_invalid');return$number;}
    /** @param array<string,mixed> $input */private function positive(array$input,string$key):float{$value=$this->number($input,$key);if($value<=0)throw new EngineeringCalculatorException('engineering_input_invalid');return$value;}
    /** @param array<string,mixed> $input */private function nonNegative(array$input,string$key):float{$value=$this->number($input,$key);if($value<0)throw new EngineeringCalculatorException('engineering_input_invalid');return$value;}
    /** @param array<string,mixed> $input */private function percentage(array$input,string$key):float{$value=$this->nonNegative($input,$key);if($value>100)throw new EngineeringCalculatorException('engineering_input_invalid');return$value;}
    /** @param array<string,mixed> $input */private function text(array$input,string$key):string{$value=$input[$key]??null;if(!is_string($value)||trim($value)===''||mb_strlen(trim($value))>180)throw new EngineeringCalculatorException('engineering_input_invalid');return trim($value);}
    private function round(float $value,int $precision=2):float{return round($value,$precision);}
}
